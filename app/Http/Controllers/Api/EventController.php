<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Models\EventGallery;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Laravel\Sanctum\PersonalAccessToken;

class EventController extends Controller
{
    private const MAX_IMAGE_SIZE = 102400; // 100MB in KB

    private function getAuthenticatedUser(Request $request)
    {
        $authHeader = $request->header('Authorization');

        if (!$authHeader || !str_starts_with($authHeader, 'Bearer ')) {
            return null;
        }

        $token = substr($authHeader, 7);
        $accessToken = PersonalAccessToken::findToken($token);

        return $accessToken ? $accessToken->tokenable : null;
    }

    public function index(Request $request): JsonResponse
    {
        $user = $this->getAuthenticatedUser($request);
        $isAdmin = $user && $user->is_admin;

        $ordering = $request->get('ordering');
        $sortBy = $request->get('sort_by', 'start_date');
        $sortOrder = $request->get('sort_order', 'asc');

        if ($ordering) {
            $sortOrder = str_starts_with($ordering, '-') ? 'desc' : 'asc';
            $sortBy = ltrim($ordering, '-');
        }

        $allowedColumns = [
            'id',
            'title',
            'status',
            'start_date',
            'end_date',
            'location',
            'created_at',
            'updated_at',
        ];

        if (!in_array($sortBy, $allowedColumns, true)) {
            $sortBy = 'start_date';
            $sortOrder = 'asc';
        }

        $cacheKey = 'events_index_' . md5(json_encode([
            'status' => $request->get('status'),
            'search' => $request->get('search'),
            'ordering' => $ordering,
            'sort_by' => $sortBy,
            'sort_order' => $sortOrder,
            'per_page' => $request->get('per_page', 15),
            'page' => $request->get('page', 1),
            'is_admin' => $isAdmin,
        ]));

        $shouldCache = !$isAdmin && !$request->filled('search');

        if ($shouldCache && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);

            $response = response()->json([
                'success' => true,
                'data' => $cached['data'],
            ]);

            return $this->addCacheHeaders($response, $cached['etag'], $cached['last_modified']);
        }

        $query = Event::with('galleries');

        if (!$isAdmin) {
            $query->published();
        }

        if ($request->filled('status') && $isAdmin && $request->status !== 'ALL') {
            $query->where('status', $request->status);
        }

        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('short_description', 'like', "%{$search}%")
                    ->orWhere('location', 'like', "%{$search}%");
            });
        }

        $query->orderBy($sortBy, $sortOrder);

        $events = $query->paginate($request->get('per_page', 15));

        $events->getCollection()->each(function ($event) {
            $this->addImageUrls($event);
        });

        $etag = md5(json_encode($events));
        $lastModified = $events->getCollection()->max('updated_at') ?? now();

        if (!$lastModified instanceof \Carbon\CarbonInterface) {
            $lastModified = now();
        }

        if ($shouldCache) {
            Cache::put($cacheKey, [
                'data' => $events,
                'etag' => $etag,
                'last_modified' => $lastModified,
            ], now()->addMinutes(10));
        }

        $response = response()->json([
            'success' => true,
            'data' => $events,
        ]);

        return $this->addCacheHeaders($response, $etag, $lastModified);
    }

    public function show(Event $event, Request $request): JsonResponse
    {
        $user = $this->getAuthenticatedUser($request);
        $isAdmin = $user && $user->is_admin;

        $event->refresh();

        if (strtolower($event->status ?? '') !== 'published' && !$isAdmin) {
            return response()->json([
                'success' => false,
                'message' => 'Event not found',
            ], 404);
        }

        $etag = md5($event->id . optional($event->updated_at)->timestamp);

        if ($request->header('If-None-Match') === '"' . $etag . '"') {
            return response()->json([], 304)->withHeaders([
                'ETag' => '"' . $etag . '"',
                'Cache-Control' => 'public, max-age=600',
            ]);
        }

        $cacheKey = 'event_' . $event->id . '_' . optional($event->updated_at)->timestamp;
        $shouldCache = !$isAdmin && strtolower($event->status ?? '') === 'published';

        if ($shouldCache && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);

            $response = response()->json([
                'success' => true,
                'data' => $cached['data'],
            ]);

            return $this->addCacheHeaders($response, $cached['etag'], $cached['last_modified']);
        }

        $event->load('galleries');
        $this->addImageUrls($event);

        $lastModified = $event->updated_at ?? now();

        if ($shouldCache) {
            Cache::put($cacheKey, [
                'data' => $event,
                'etag' => $etag,
                'last_modified' => $lastModified,
            ], now()->addMinutes(15));
        }

        $response = response()->json([
            'success' => true,
            'data' => $event,
        ]);

        return $this->addCacheHeaders($response, $etag, $lastModified);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'description' => 'required|string',
            'short_description' => 'nullable|string|max:500',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after:start_date',
            'location' => 'nullable|string|max:255',
            'status' => 'nullable|in:draft,published,cancelled',

            // 100MB image limit
            'featured_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:' . self::MAX_IMAGE_SIZE,
            'galleries' => 'nullable|array',
            'galleries.*.image' => 'required|image|mimes:jpeg,png,jpg,webp|max:' . self::MAX_IMAGE_SIZE,
            'galleries.*.alt_text' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $data = $request->except(['featured_image', 'galleries']);
        $data['status'] = $data['status'] ?? 'draft';

        if ($request->hasFile('featured_image')) {
            $data['featured_image'] = $request->file('featured_image')->store('events/featured', 'public');
        }

        $event = Event::create($data);

        if ($request->has('galleries') && is_array($request->galleries)) {
            foreach ($request->galleries as $index => $gallery) {
                if (isset($gallery['image']) && $gallery['image']) {
                    $imagePath = $gallery['image']->store('events/gallery', 'public');

                    EventGallery::create([
                        'event_id' => $event->id,
                        'image_path' => $imagePath,
                        'alt_text' => $gallery['alt_text'] ?? null,
                        'sort_order' => $index,
                    ]);
                }
            }
        }

        $event->load('galleries');
        $this->addImageUrls($event);

        Cache::flush();

        return response()->json([
            'success' => true,
            'message' => 'Event created successfully',
            'data' => $event,
        ], 201);
    }

   public function update(Request $request, Event $event): JsonResponse
{
    $validator = Validator::make($request->all(), [
        'title' => 'sometimes|required|string|max:255',
        'description' => 'sometimes|required|string',
        'short_description' => 'nullable|string|max:500',
        'start_date' => 'sometimes|required|date',
        'end_date' => 'nullable|date|after:start_date',
        'location' => 'nullable|string|max:255',
        'status' => 'nullable|in:draft,published,cancelled',
        'upcoming' => 'nullable',

        // 100MB image limit
        'featured_image' => 'nullable|image|mimes:jpeg,png,jpg,webp|max:' . self::MAX_IMAGE_SIZE,
        'galleries' => 'nullable|array',
        'galleries.*.image' => 'required|image|mimes:jpeg,png,jpg,webp|max:' . self::MAX_IMAGE_SIZE,
        'galleries.*.alt_text' => 'nullable|string|max:255',
    ]);

    if ($validator->fails()) {
        return response()->json([
            'success' => false,
            'message' => 'Validation failed',
            'errors' => $validator->errors(),
        ], 422);
    }

    $data = [];

    $updateableFields = [
        'title',
        'description',
        'short_description',
        'start_date',
        'end_date',
        'location',
        'status',
        'upcoming',
        'metadata',
    ];

    $contentType = $request->header('Content-Type', '');
    $isMultipart = str_contains($contentType, 'multipart/form-data');

    if ($isMultipart && in_array($request->method(), ['PUT', 'PATCH'], true)) {
        $rawContent = file_get_contents('php://input');
        $boundary = null;

        if (preg_match('/boundary=(.+)$/i', $contentType, $matches)) {
            $boundary = trim($matches[1], '"');
        }

        $formData = [];

        if ($boundary && !empty($rawContent)) {
            $parts = explode('--' . $boundary, $rawContent);

            foreach ($parts as $part) {
                $part = trim($part);

                if (empty($part) || $part === '--') {
                    continue;
                }

                if (preg_match('/name="([^"]+)"\s*\r?\n\r?\n(.*?)(?=\r?\n--|$)/s', $part, $matches)) {
                    $fieldName = $matches[1];
                    $fieldValue = trim($matches[2]);

                    if (in_array($fieldName, $updateableFields, true)) {
                        $formData[$fieldName] = $fieldValue;
                    }
                }
            }
        }

        foreach ($updateableFields as $field) {
            if (array_key_exists($field, $formData)) {
                $data[$field] = $formData[$field];
            }
        }
    } else {
        $allRequestData = array_merge(
            $request->all(),
            $request->request->all(),
            $request->input()
        );

        foreach ($updateableFields as $field) {
            if (array_key_exists($field, $allRequestData)) {
                $data[$field] = $allRequestData[$field];
            }
        }
    }

    if (array_key_exists('short_description', $data)) {
        $data['short_description'] = $data['short_description'] ?? '';
    }

    if (array_key_exists('location', $data)) {
        $data['location'] = $data['location'] ?? '';
    }

    if (array_key_exists('upcoming', $data)) {
        $data['upcoming'] = filter_var($data['upcoming'], FILTER_VALIDATE_BOOLEAN);
    }

    if ($request->hasFile('featured_image')) {
        if ($event->featured_image) {
            Storage::disk('public')->delete($event->featured_image);
        }

        $data['featured_image'] = $request->file('featured_image')->store('events/featured', 'public');
    }

    if (!empty($data)) {
        $event->update($data);
        $event->refresh();
    }

    $this->clearEventCache($event);

    if ($request->has('galleries') && is_array($request->galleries)) {
        foreach ($event->galleries as $gallery) {
            Storage::disk('public')->delete($gallery->image_path);
            $gallery->delete();
        }

        foreach ($request->galleries as $index => $gallery) {
            if (isset($gallery['image']) && $gallery['image']) {
                $imagePath = $gallery['image']->store('events/gallery', 'public');

                EventGallery::create([
                    'event_id' => $event->id,
                    'image_path' => $imagePath,
                    'alt_text' => $gallery['alt_text'] ?? null,
                    'sort_order' => $index,
                ]);
            }
        }
    }

    $event->load('galleries');
    $this->addImageUrls($event);

    return response()->json([
        'success' => true,
        'message' => 'Event updated successfully',
        'data' => $event,
    ]);
}

    public function destroy(Event $event): JsonResponse
    {
        try {
            $event->load('galleries');

            if ($event->featured_image) {
                Storage::disk('public')->delete($event->featured_image);
            }

            foreach ($event->galleries as $gallery) {
                if ($gallery->image_path) {
                    Storage::disk('public')->delete($gallery->image_path);
                }
            }

            $event->galleries()->delete();

            $this->clearEventCache($event);

            $event->delete();

            Cache::flush();

            return response()->json([
                'success' => true,
                'message' => 'Event deleted successfully',
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to delete event',
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    public function addGallery(Request $request, Event $event): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            // 100MB image limit
            'image' => 'required|image|mimes:jpeg,png,jpg,webp|max:' . self::MAX_IMAGE_SIZE,
            'alt_text' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $imagePath = $request->file('image')->store('events/gallery', 'public');

        $gallery = EventGallery::create([
            'event_id' => $event->id,
            'image_path' => $imagePath,
            'alt_text' => $request->alt_text,
            'sort_order' => ($event->galleries()->max('sort_order') ?? -1) + 1,
        ]);

        $event->refresh();
        $this->clearEventCache($event);

        return response()->json([
            'success' => true,
            'message' => 'Gallery image added successfully',
            'data' => $gallery,
        ]);
    }

    public function removeGallery(Event $event, EventGallery $gallery): JsonResponse
    {
        if ($gallery->event_id !== $event->id) {
            return response()->json([
                'success' => false,
                'message' => 'Gallery image not found for this event',
            ], 404);
        }

        Storage::disk('public')->delete($gallery->image_path);
        $gallery->delete();

        $event->refresh();
        $this->clearEventCache($event);

        return response()->json([
            'success' => true,
            'message' => 'Gallery image removed successfully',
        ]);
    }

    public function updateStatus(Request $request, Event $event): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:draft,published,cancelled',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors(),
            ], 422);
        }

        $oldStatus = $event->status;

        $event->update([
            'status' => $request->status,
        ]);

        $event->refresh();
        $this->clearEventCache($event);

        $statusMessages = [
            'draft' => 'Event moved to draft',
            'published' => 'Event published successfully',
            'cancelled' => 'Event cancelled',
        ];

        return response()->json([
            'success' => true,
            'message' => $statusMessages[$request->status] ?? 'Event status updated successfully',
            'data' => [
                'id' => $event->id,
                'title' => $event->title,
                'status' => $event->status,
                'previous_status' => $oldStatus,
                'updated_at' => $event->updated_at,
            ],
        ]);
    }

    private function addImageUrls($event): void
    {
        $diskUrl = config('filesystems.disks.public.url');
        $baseUrl = $diskUrl
            ? rtrim($diskUrl, '/') . '/'
            : rtrim(url('/storage'), '/') . '/';

        if ($event->featured_image) {
            $event->featured_image_url = $baseUrl . ltrim($event->featured_image, '/');
        }

        if ($event->galleries) {
            $event->galleries->each(function ($gallery) use ($baseUrl) {
                $gallery->image_url = $baseUrl . ltrim($gallery->image_path, '/');
            });
        }
    }

    private function addCacheHeaders($response, $etag, $lastModified)
    {
        if (!$lastModified instanceof \Carbon\CarbonInterface) {
            $lastModified = now();
        }

        return $response->withHeaders([
            'ETag' => '"' . $etag . '"',
            'Last-Modified' => $lastModified->toRfc7231String(),
            'Cache-Control' => 'public, max-age=600',
        ]);
    }

    private function clearEventCache($event): void
    {
        $updatedAt = $event->updated_at ?? now();
        $cacheKey = 'event_' . $event->id . '_' . $updatedAt->timestamp;

        Cache::forget($cacheKey);
        Cache::flush();
    }
}