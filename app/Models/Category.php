<?php

namespace App\Models;

use App\Models\Concerns\HasAudit;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

class Category extends Model
{
    use HasFactory, HasAudit;

    public const TYPE_SPAREPART = 'sparepart';
    public const TYPE_SERVICE = 'service';

    public const TYPES = [
        self::TYPE_SPAREPART => 'Sparepart',
        self::TYPE_SERVICE => 'Jasa',
    ];

    protected $fillable = ['type', 'name', 'is_active', 'created_by', 'updated_by'];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected $attributes = [
        'is_active' => true,
    ];

    public function scopeOfType($query, string $type)
    {
        return $query->where('type', $type);
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /**
     * Active categories of a type for a dropdown, plus the currently assigned
     * one even when it has been deactivated so editing keeps it selectable.
     */
    public static function optionsFor(string $type, ?int $includeId = null): Collection
    {
        return static::ofType($type)
            ->where(function ($query) use ($includeId) {
                $query->where('is_active', true)
                    ->when($includeId, fn ($inner) => $inner->orWhere('id', $includeId));
            })
            ->orderBy('name')
            ->get();
    }

    /**
     * Active categories of a type keyed by their upper-cased name, for matching
     * the free-text "Kategori" column of an Excel import.
     *
     * @return Collection<string, Category>
     */
    public static function activeByNormalizedName(string $type): Collection
    {
        return static::ofType($type)->active()->get()
            ->keyBy(fn (Category $category) => static::normalizeName($category->name));
    }

    public static function normalizeName(string $name): string
    {
        return mb_strtoupper(trim($name));
    }

    public function typeLabel(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function spareparts()
    {
        return $this->hasMany(Sparepart::class);
    }

    public function serviceCatalogs()
    {
        return $this->hasMany(ServiceCatalog::class);
    }
}
