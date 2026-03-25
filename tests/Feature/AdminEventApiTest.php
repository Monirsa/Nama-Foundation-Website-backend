<?php

use App\Models\Event;
use App\Models\EventGallery;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    // Create an admin user
    $this->admin = User::factory()->create([
        'is_admin' => true,
        'email' => 'admin@test.com',
        'password' => bcrypt('password'),
    ]);

    // Create a Sanctum token for the admin
    $this->token = $this->admin->createToken('test-token')->plainTextToken;

    // Fake S3 storage for testing
    Storage::fake('s3');
});

test('admin can create an event', function () {
    $eventData = [
        'title' => 'Test Event',
        'description' => 'This is a test event description',
        'short_description' => 'Short description',
        'start_date' => now()->addDays(7)->toDateString(),
        'end_date' => now()->addDays(8)->toDateString(),
        'location' => 'Test Location',
        'status' => 'draft',
    ];

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->postJson('/api/v1/admin/events', $eventData);

    $response->assertStatus(201)
        ->assertJson([
            'success' => true,
            'message' => 'Event created successfully',
        ])
        ->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'id',
                'title',
                'description',
                'start_date',
                'end_date',
                'location',
                'status',
            ],
        ]);

    $this->assertDatabaseHas('events', [
        'title' => 'Test Event',
        'status' => 'draft',
    ]);
});

test('admin can create an event with featured image', function () {
    $image = UploadedFile::fake()->image('event.jpg', 800, 600);

    $eventData = [
        'title' => 'Test Event with Image',
        'description' => 'This is a test event with image',
        'start_date' => now()->addDays(7)->toDateString(),
        'status' => 'published',
        'featured_image' => $image,
    ];

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->postJson('/api/v1/admin/events', $eventData);

    $response->assertStatus(201);

    $event = Event::where('title', 'Test Event with Image')->first();
    expect($event->featured_image)->not->toBeNull();
    Storage::disk('s3')->assertExists($event->featured_image);
});

test('admin can create an event with galleries', function () {
    $image1 = UploadedFile::fake()->image('gallery1.jpg');
    $image2 = UploadedFile::fake()->image('gallery2.jpg');

    $eventData = [
        'title' => 'Test Event with Galleries',
        'description' => 'This is a test event with galleries',
        'start_date' => now()->addDays(7)->toDateString(),
        'status' => 'published',
        'galleries' => [
            [
                'image' => $image1,
                'alt_text' => 'Gallery Image 1',
            ],
            [
                'image' => $image2,
                'alt_text' => 'Gallery Image 2',
            ],
        ],
    ];

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->postJson('/api/v1/admin/events', $eventData);

    $response->assertStatus(201);

    $event = Event::where('title', 'Test Event with Galleries')->first();
    expect($event->galleries)->toHaveCount(2);
    expect($event->galleries->first()->alt_text)->toBe('Gallery Image 1');
});

test('admin can get list of events', function () {
    Event::factory()->count(3)->create([
        'status' => 'published',
    ]);

    Event::factory()->create([
        'status' => 'draft',
    ]);

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->getJson('/api/v1/admin/events');

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
        ])
        ->assertJsonStructure([
            'success',
            'data' => [
                'data' => [
                    '*' => [
                        'id',
                        'title',
                        'description',
                        'status',
                    ],
                ],
            ],
        ]);

    // Admin should see all events including drafts
    $responseData = $response->json('data.data');
    expect(count($responseData))->toBe(4);
});

test('admin can get a specific event', function () {
    $event = Event::factory()->create([
        'title' => 'Specific Event',
        'status' => 'draft',
    ]);

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->getJson("/api/v1/admin/events/{$event->id}");

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'data' => [
                'id' => $event->id,
                'title' => 'Specific Event',
            ],
        ]);
});

test('admin can update an event', function () {
    $event = Event::factory()->create([
        'title' => 'Original Title',
        'status' => 'draft',
    ]);

    $updateData = [
        'title' => 'Updated Title',
        'description' => 'Updated description',
        'status' => 'published',
    ];

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->putJson("/api/v1/admin/events/{$event->id}", $updateData);

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Event updated successfully',
        ]);

    $this->assertDatabaseHas('events', [
        'id' => $event->id,
        'title' => 'Updated Title',
        'status' => 'published',
    ]);
});

test('admin can update an event with all fields', function () {
    $event = Event::factory()->create([
        'title' => 'Original Event',
        'description' => 'Original description',
        'short_description' => 'Original short',
        'location' => 'Original location',
        'status' => 'draft',
    ]);

    $updateData = [
        'title' => 'Updated Event Title',
        'description' => 'Updated event description',
        'short_description' => 'Updated short description',
        'start_date' => now()->addDays(10)->format('Y-m-d H:i:s'),
        'end_date' => now()->addDays(11)->format('Y-m-d H:i:s'),
        'location' => 'Updated Location',
        'status' => 'published',
    ];

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->putJson("/api/v1/admin/events/{$event->id}", $updateData);

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Event updated successfully',
        ]);

    $this->assertDatabaseHas('events', [
        'id' => $event->id,
        'title' => 'Updated Event Title',
        'location' => 'Updated Location',
        'status' => 'published',
    ]);
});

test('admin can update event with featured image', function () {
    $event = Event::factory()->create([
        'title' => 'Event with Image',
        'featured_image' => 'events/featured/old-image.jpg',
    ]);

    // Create the old image in storage
    Storage::disk('s3')->put('events/featured/old-image.jpg', 'fake content');

    $newImage = UploadedFile::fake()->image('new-featured.jpg', 800, 600);

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->post("/api/v1/admin/events/{$event->id}", [
        '_method' => 'PUT',
        'title' => $event->title,
        'description' => $event->description,
        'start_date' => $event->start_date->format('Y-m-d H:i:s'),
        'featured_image' => $newImage,
    ]);

    $response->assertStatus(200);

    $event->refresh();
    expect($event->featured_image)->not->toBe('events/featured/old-image.jpg');
    expect($event->featured_image)->toContain('events/featured/');
    Storage::disk('s3')->assertExists($event->featured_image);
    // Old image should be deleted
    Storage::disk('s3')->assertMissing('events/featured/old-image.jpg');
});

test('admin can update event with galleries replacing existing', function () {
    $event = Event::factory()->create();
    
    // Create existing galleries
    $existingGallery1 = EventGallery::factory()->create([
        'event_id' => $event->id,
        'image_path' => 'events/gallery/old1.jpg',
        'sort_order' => 0,
    ]);
    $existingGallery2 = EventGallery::factory()->create([
        'event_id' => $event->id,
        'image_path' => 'events/gallery/old2.jpg',
        'sort_order' => 1,
    ]);

    // Create old images in storage
    Storage::disk('s3')->put('events/gallery/old1.jpg', 'fake content');
    Storage::disk('s3')->put('events/gallery/old2.jpg', 'fake content');

    $newImage1 = UploadedFile::fake()->image('new-gallery1.jpg');
    $newImage2 = UploadedFile::fake()->image('new-gallery2.jpg');
    $newImage3 = UploadedFile::fake()->image('new-gallery3.jpg');

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->post("/api/v1/admin/events/{$event->id}", [
        '_method' => 'PUT',
        'title' => $event->title,
        'description' => $event->description,
        'start_date' => $event->start_date->format('Y-m-d H:i:s'),
        'galleries' => [
            ['image' => $newImage1, 'alt_text' => 'New Image 1'],
            ['image' => $newImage2, 'alt_text' => 'New Image 2'],
            ['image' => $newImage3, 'alt_text' => 'New Image 3'],
        ],
    ]);

    $response->assertStatus(200);

    $event->refresh();
    // Old galleries should be deleted
    expect($event->galleries)->toHaveCount(3);
    expect($event->galleries->pluck('alt_text')->toArray())->toBe(['New Image 1', 'New Image 2', 'New Image 3']);
    
    // Old images should be deleted
    Storage::disk('s3')->assertMissing('events/gallery/old1.jpg');
    Storage::disk('s3')->assertMissing('events/gallery/old2.jpg');
    
    // New images should exist
    foreach ($event->galleries as $gallery) {
        Storage::disk('s3')->assertExists($gallery->image_path);
    }
});

test('admin can update event without affecting existing galleries', function () {
    $event = Event::factory()->create();
    
    // Create existing galleries
    $existingGallery = EventGallery::factory()->create([
        'event_id' => $event->id,
        'image_path' => 'events/gallery/existing.jpg',
        'alt_text' => 'Existing Gallery',
        'sort_order' => 0,
    ]);

    Storage::disk('s3')->put('events/gallery/existing.jpg', 'fake content');

    // Update event without sending galleries
    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->putJson("/api/v1/admin/events/{$event->id}", [
        'title' => 'Updated Title',
        'description' => 'Updated description',
        'start_date' => $event->start_date->format('Y-m-d H:i:s'),
    ]);

    $response->assertStatus(200);

    $event->refresh();
    // Existing galleries should be preserved
    expect($event->galleries)->toHaveCount(1);
    expect($event->galleries->first()->alt_text)->toBe('Existing Gallery');
    Storage::disk('s3')->assertExists('events/gallery/existing.jpg');
});

test('admin can partially update an event', function () {
    $event = Event::factory()->create([
        'title' => 'Original Title',
        'description' => 'Original description',
        'location' => 'Original Location',
        'status' => 'draft',
    ]);

    // Only update title and status
    $updateData = [
        'title' => 'Partially Updated Title',
        'status' => 'published',
    ];

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->putJson("/api/v1/admin/events/{$event->id}", $updateData);

    $response->assertStatus(200);

    $event->refresh();
    expect($event->title)->toBe('Partially Updated Title');
    expect($event->status)->toBe('published');
    // Other fields should remain unchanged
    expect($event->description)->toBe('Original description');
    expect($event->location)->toBe('Original Location');
});

test('admin can update event with date format YYYY-MM-DD HH:MM:SS', function () {
    $event = Event::factory()->create([
        'start_date' => now()->addDays(5),
        'end_date' => now()->addDays(6),
    ]);

    $newStartDate = now()->addDays(15)->format('Y-m-d H:i:s');
    $newEndDate = now()->addDays(16)->format('Y-m-d H:i:s');

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->putJson("/api/v1/admin/events/{$event->id}", [
        'title' => $event->title,
        'description' => $event->description,
        'start_date' => $newStartDate,
        'end_date' => $newEndDate,
    ]);

    $response->assertStatus(200);

    $event->refresh();
    expect($event->start_date->format('Y-m-d H:i:s'))->toBe($newStartDate);
    expect($event->end_date->format('Y-m-d H:i:s'))->toBe($newEndDate);
});

test('admin can update event using POST with _method PUT', function () {
    $event = Event::factory()->create([
        'title' => 'Original Title',
    ]);

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->postJson("/api/v1/admin/events/{$event->id}", [
        '_method' => 'PUT',
        'title' => 'Updated via POST',
        'description' => $event->description,
        'start_date' => $event->start_date->format('Y-m-d H:i:s'),
    ]);

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Event updated successfully',
        ]);

    $this->assertDatabaseHas('events', [
        'id' => $event->id,
        'title' => 'Updated via POST',
    ]);
});

test('admin cannot update event with invalid end date', function () {
    $event = Event::factory()->create([
        'start_date' => now()->addDays(10),
        'end_date' => now()->addDays(11),
    ]);

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->putJson("/api/v1/admin/events/{$event->id}", [
        'title' => $event->title,
        'description' => $event->description,
        'start_date' => now()->addDays(10)->format('Y-m-d H:i:s'),
        'end_date' => now()->addDays(5)->format('Y-m-d H:i:s'), // Before start date
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['end_date']);
});

test('admin cannot update event with invalid status', function () {
    $event = Event::factory()->create();

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->putJson("/api/v1/admin/events/{$event->id}", [
        'title' => $event->title,
        'description' => $event->description,
        'start_date' => $event->start_date->format('Y-m-d H:i:s'),
        'status' => 'invalid_status',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
});

test('admin can delete an event', function () {
    $event = Event::factory()->create();

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->deleteJson("/api/v1/admin/events/{$event->id}");

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Event deleted successfully',
        ]);

    $this->assertDatabaseMissing('events', [
        'id' => $event->id,
    ]);
});

test('admin can add gallery image to an event', function () {
    $event = Event::factory()->create();
    $image = UploadedFile::fake()->image('gallery.jpg');

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->postJson("/api/v1/admin/events/{$event->id}/galleries", [
        'image' => $image,
        'alt_text' => 'Gallery Image',
    ]);

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Gallery image added successfully',
        ])
        ->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'id',
                'event_id',
                'image_path',
                'alt_text',
            ],
        ]);

    $event->refresh();
    expect($event->galleries)->toHaveCount(1);
    expect($event->galleries->first()->alt_text)->toBe('Gallery Image');
});

test('admin can remove gallery image from an event', function () {
    $event = Event::factory()->create();
    $gallery = EventGallery::factory()->create([
        'event_id' => $event->id,
        'image_path' => 'events/gallery/test.jpg',
    ]);

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->deleteJson("/api/v1/admin/events/{$event->id}/galleries/{$gallery->id}");

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Gallery image removed successfully',
        ]);

    $this->assertDatabaseMissing('event_galleries', [
        'id' => $gallery->id,
    ]);
});

test('admin cannot remove gallery from different event', function () {
    $event1 = Event::factory()->create();
    $event2 = Event::factory()->create();
    $gallery = EventGallery::factory()->create([
        'event_id' => $event1->id,
    ]);

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->deleteJson("/api/v1/admin/events/{$event2->id}/galleries/{$gallery->id}");

    $response->assertStatus(404)
        ->assertJson([
            'success' => false,
            'message' => 'Gallery image not found for this event',
        ]);
});

test('admin can update event status', function () {
    $event = Event::factory()->create([
        'status' => 'draft',
    ]);

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->patchJson("/api/v1/admin/events/{$event->id}/status", [
        'status' => 'published',
    ]);

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Event published successfully',
        ])
        ->assertJsonStructure([
            'success',
            'message',
            'data' => [
                'id',
                'title',
                'status',
                'previous_status',
                'updated_at',
            ],
        ]);

    $event->refresh();
    expect($event->status)->toBe('published');
});

test('admin can update event status to cancelled', function () {
    $event = Event::factory()->create([
        'status' => 'published',
    ]);

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->patchJson("/api/v1/admin/events/{$event->id}/status", [
        'status' => 'cancelled',
    ]);

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Event cancelled',
        ]);

    $event->refresh();
    expect($event->status)->toBe('cancelled');
});

test('admin can update event status to draft', function () {
    $event = Event::factory()->create([
        'status' => 'published',
    ]);

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->patchJson("/api/v1/admin/events/{$event->id}/status", [
        'status' => 'draft',
    ]);

    $response->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Event moved to draft',
        ]);

    $event->refresh();
    expect($event->status)->toBe('draft');
});

test('non-admin user cannot access admin routes', function () {
    $nonAdmin = User::factory()->create([
        'is_admin' => false,
    ]);

    $token = $nonAdmin->createToken('test-token')->plainTextToken;

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $token,
        'Accept' => 'application/json',
    ])->getJson('/api/v1/admin/events');

    $response->assertStatus(403);
});

test('unauthenticated user cannot access admin routes', function () {
    $response = $this->withHeaders([
        'Accept' => 'application/json',
    ])->getJson('/api/v1/admin/events');

    $response->assertStatus(401);
});

test('event creation requires validation', function () {
    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->postJson('/api/v1/admin/events', []);

    $response->assertStatus(422)
        ->assertJson([
            'success' => false,
            'message' => 'Validation failed',
        ])
        ->assertJsonValidationErrors(['title', 'description', 'start_date']);
});

test('event status update requires valid status', function () {
    $event = Event::factory()->create();

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->patchJson("/api/v1/admin/events/{$event->id}/status", [
        'status' => 'invalid_status',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['status']);
});

test('gallery image upload requires image file', function () {
    $event = Event::factory()->create();

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->postJson("/api/v1/admin/events/{$event->id}/galleries", [
        'alt_text' => 'Test',
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['image']);
});

test('gallery image upload validates file size', function () {
    $event = Event::factory()->create();
    // Create a fake file larger than 2MB (2048 KB)
    $largeImage = UploadedFile::fake()->image('large.jpg')->size(3000);

    $response = $this->withHeaders([
        'Authorization' => 'Bearer ' . $this->token,
        'Accept' => 'application/json',
    ])->postJson("/api/v1/admin/events/{$event->id}/galleries", [
        'image' => $largeImage,
    ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['image']);
});

