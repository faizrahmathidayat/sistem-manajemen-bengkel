<?php

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Sparepart extends Model
{
    use HasFactory, HasAudit;

    protected $fillable = ['code', 'name', 'category_id', 'is_active'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    public function sparepartBranches()
    {
        return $this->hasMany(SparepartBranch::class);
    }

    public function category()
    {
        return $this->belongsTo(Category::class);
    }
}
