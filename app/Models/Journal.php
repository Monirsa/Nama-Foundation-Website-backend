<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Journal extends Model
{
    use HasFactory;

    protected $fillable = [
        'title',
        'content',
        'excerpt',
        'publication_date',
        'category',
        'resource_type', // ✅ NEW
        'description',
        'journal_pdf',
        'cover_image',
        'featured_image',
        'status',
        'published_at',
        'metadata',
    ];

    protected $casts = [
        'published_at' => 'datetime',
        'metadata' => 'array',
    ];

    /*
    |--------------------------------------------------------------------------
    | Scopes
    |--------------------------------------------------------------------------
    */

    public function scopePublished($query)
    {
        return $query->where('status', 'published');
    }

    public function scopeDraft($query)
    {
        return $query->where('status', 'draft');
    }

    public function scopeLatest($query)
    {
        return $query->orderBy('published_at', 'desc');
    }

    // ✅ NEW: filter by type
    public function scopeType($query, $type)
    {
        return $query->where('resource_type', $type);
    }

    /*
    |--------------------------------------------------------------------------
    | Accessors
    |--------------------------------------------------------------------------
    */

    public function getIsPublishedAttribute()
    {
        return $this->status === 'published';
    }

    // ✅ Optional: nice label (for frontend/admin if needed)
    public function getResourceTypeLabelAttribute()
    {
        return $this->resource_type === 'impact_report'
            ? 'Impact Report'
            : 'NAMA Insight';
    }
}
