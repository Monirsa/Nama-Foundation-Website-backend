<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Journal;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class JournalController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $isAdmin = $request->user() && $request->user()->is_admin;

        $cacheKey = 'journals_index_' . md5(json_encode([
            'status' => $request->get('status'),
            'resource_type' => $request->get('resource_type'),
            'search' => $request->get('search'),
            'sort_by' => $request->get('sort_by', 'published_at'),
            'sort_order' => $request->get('sort_order', 'desc'),
            'per_page' => $request->get('per_page', 15),
            'page' => $request->get('page', 1),
            'is_admin' => $isAdmin,
        ]));

        $shouldCache = !$isAdmin && !$request->has('search');

        if ($shouldCache && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);

            $response = response()->json([
                'success' => true,
                'data' => $cached['data']
            ]);

            return $this->addCacheHeaders($response, $cached['etag'], $cached['last_modified']);
        }

        $query = Journal::query();

        if (!$isAdmin) {
            $query->published();
        }

        if ($request->has('status') && $isAdmin) {
            $query->where('status', $request->status);
        }

        if ($request->filled('resource_type')) {
            $query->where('resource_type', $request->resource_type);
        }

        if ($request->has('search')) {
            $search = $request->search;

            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                    ->orWhere('content', 'like', "%{$search}%")
                    ->orWhere('description', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('resource_type', 'like', "%{$search}%");
            });
        }

        $sortBy = $request->get('sort_by', 'published_at');
        $sortOrder = $request->get('sort_order', 'desc');

        $query->orderBy($sortBy, $sortOrder);

        $journals = $query->paginate($request->get('per_page', 15));

        $journals->getCollection()->each(function ($journal) {
            $this->addImageUrls($journal);
        });

        $etag = md5(json_encode($journals));
        $lastModified = $journals->getCollection()->max('updated_at') ?? now();

        if ($shouldCache) {
            Cache::put($cacheKey, [
                'data' => $journals,
                'etag' => $etag,
                'last_modified' => $lastModified,
            ], now()->addMinutes(10));
        }

        $response = response()->json([
            'success' => true,
            'data' => $journals
        ]);

        return $this->addCacheHeaders($response, $etag, $lastModified);
    }

    public function show(Journal $journal, Request $request): JsonResponse
    {
        $isAdmin = $request->user() && $request->user()->is_admin;

        if (!$journal->is_published && !$isAdmin) {
            return response()->json([
                'success' => false,
                'message' => 'Journal not found'
            ], 404);
        }

        $etag = md5($journal->id . $journal->updated_at->timestamp);

        if ($request->header('If-None-Match') === '"' . $etag . '"') {
            return response()->json([], 304)->withHeaders([
                'ETag' => '"' . $etag . '"',
                'Cache-Control' => 'public, max-age=900',
            ]);
        }

        $cacheKey = 'journal_' . $journal->id . '_' . $journal->updated_at->timestamp;
        $shouldCache = !$isAdmin && $journal->is_published;

        if ($shouldCache && Cache::has($cacheKey)) {
            $cached = Cache::get($cacheKey);

            $response = response()->json([
                'success' => true,
                'data' => $cached['data']
            ]);

            return $this->addCacheHeaders($response, $cached['etag'], $cached['last_modified']);
        }

        $this->addImageUrls($journal);

        $lastModified = $journal->updated_at;

        if ($shouldCache) {
            Cache::put($cacheKey, [
                'data' => $journal,
                'etag' => $etag,
                'last_modified' => $lastModified,
            ], now()->addMinutes(15));
        }

        $response = response()->json([
            'success' => true,
            'data' => $journal
        ]);

        return $this->addCacheHeaders($response, $etag, $lastModified);
    }

    public function store(Request $request): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'required|string|max:255',
            'content' => 'nullable|string',
            'excerpt' => 'nullable|string|max:1000',
            'publication_date' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'resource_type' => 'required|string|in:nama_insight,impact_report',
            'description' => 'required|string',

            // Upload limits
            // 51200 KB = 50 MB
            // 20480 KB = 20 MB
            'journal_pdf' => 'required|file|mimes:pdf|max:51200',
            'cover_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:20480',
            'featured_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:20480',

            'status' => 'nullable|in:draft,published',
            'published_at' => 'nullable|date',
            'metadata' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $request->except(['journal_pdf', 'cover_image', 'featured_image']);

        if (!isset($data['content']) || empty($data['content'])) {
            $data['content'] = $data['description'];
        }

        if (!isset($data['status']) || empty($data['status'])) {
            $data['status'] = 'draft';
        }

        if (!isset($data['resource_type']) || empty($data['resource_type'])) {
            $data['resource_type'] = 'nama_insight';
        }

        if ($request->hasFile('journal_pdf')) {
            $data['journal_pdf'] = $request->file('journal_pdf')->store('journals/pdfs', 'public');
        }

        if ($request->hasFile('cover_image')) {
            $data['cover_image'] = $request->file('cover_image')->store('journals/covers', 'public');
        }

        if ($request->hasFile('featured_image')) {
            $data['featured_image'] = $request->file('featured_image')->store('journals', 'public');
        }

        if (
            isset($data['status']) &&
            $data['status'] === 'published' &&
            empty($data['published_at'] ?? null)
        ) {
            $data['published_at'] = now();
        }

        $journal = Journal::create($data);

        $this->addImageUrls($journal);

        Cache::flush();

        return response()->json([
            'success' => true,
            'message' => 'Journal created successfully',
            'data' => $journal
        ], 201);
    }

    public function update(Request $request, Journal $journal): JsonResponse
    {
        $validator = Validator::make($request->all(), [
            'title' => 'sometimes|required|string|max:255',
            'content' => 'nullable|string',
            'excerpt' => 'nullable|string|max:1000',
            'publication_date' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'resource_type' => 'sometimes|required|string|in:nama_insight,impact_report',
            'description' => 'sometimes|required|string',

            // Upload limits
            // 51200 KB = 50 MB
            // 20480 KB = 20 MB
            'journal_pdf' => 'nullable|file|mimes:pdf|max:51200',
            'cover_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:20480',
            'featured_image' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:20480',

            'status' => 'nullable|in:draft,published',
            'published_at' => 'nullable|date',
            'metadata' => 'nullable|array',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Validation failed',
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $request->except(['journal_pdf', 'cover_image', 'featured_image']);

        if (array_key_exists('content', $data) && empty($data['content'])) {
            $data['content'] = $data['description'] ?? $journal->description ?? '';
        }

        if ($request->hasFile('journal_pdf')) {
            if ($journal->journal_pdf) {
                Storage::disk('public')->delete($journal->journal_pdf);
            }

            $data['journal_pdf'] = $request->file('journal_pdf')->store('journals/pdfs', 'public');
        }

        if ($request->hasFile('cover_image')) {
            if ($journal->cover_image) {
                Storage::disk('public')->delete($journal->cover_image);
            }

            $data['cover_image'] = $request->file('cover_image')->store('journals/covers', 'public');
        }

        if ($request->hasFile('featured_image')) {
            if ($journal->featured_image) {
                Storage::disk('public')->delete($journal->featured_image);
            }

            $data['featured_image'] = $request->file('featured_image')->store('journals', 'public');
        }

        if (
            isset($data['status']) &&
            $data['status'] === 'published' &&
            !$journal->published_at &&
            empty($data['published_at'] ?? null)
        ) {
            $data['published_at'] = now();
        }

        $journal->update($data);

        $this->clearJournalCache($journal);

        $journal->refresh();

        $this->addImageUrls($journal);

        return response()->json([
            'success' => true,
            'message' => 'Journal updated successfully',
            'data' => $journal
        ]);
    }

    public function updateStatus(Journal $journal): JsonResponse
    {
        $newStatus = $journal->status === 'published' ? 'draft' : 'published';

        $data = [
            'status' => $newStatus
        ];

        if ($newStatus === 'published') {
            $data['published_at'] = now();
        }

        $journal->update($data);
        $journal->refresh();

        $this->clearJournalCache($journal);

        $this->addImageUrls($journal);

        return response()->json([
            'success' => true,
            'message' => "Journal status changed to {$newStatus} successfully",
            'data' => $journal
        ]);
    }

    public function destroy(Journal $journal): JsonResponse
    {
        if ($journal->featured_image) {
            Storage::disk('public')->delete($journal->featured_image);
        }

        if ($journal->cover_image) {
            Storage::disk('public')->delete($journal->cover_image);
        }

        if ($journal->journal_pdf) {
            Storage::disk('public')->delete($journal->journal_pdf);
        }

        $this->clearJournalCache($journal);

        $journal->delete();

        Cache::flush();

        return response()->json([
            'success' => true,
            'message' => 'Journal deleted successfully'
        ]);
    }

    private function addImageUrls($journal): void
    {
        if ($journal->featured_image) {
            $journal->featured_image_url = asset('storage/' . $journal->featured_image);
        }

        if ($journal->cover_image) {
            $journal->cover_image_url = asset('storage/' . $journal->cover_image);
        }

        if ($journal->journal_pdf) {
            $journal->journal_pdf_url = asset('storage/' . $journal->journal_pdf);
        }
    }

    private function addCacheHeaders($response, $etag, $lastModified)
    {
        return $response->withHeaders([
            'ETag' => '"' . $etag . '"',
            'Last-Modified' => $lastModified->toRfc7231String(),
            'Cache-Control' => 'public, max-age=900',
        ]);
    }

    private function clearJournalCache($journal): void
    {
        $cacheKey = 'journal_' . $journal->id . '_' . $journal->updated_at->timestamp;

        Cache::forget($cacheKey);
        Cache::flush();
    }
}