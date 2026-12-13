<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Manufacturer extends Model
{
    protected $fillable = ['name', 'slug', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    protected static function booted(): void
    {
        // universal_products.manufacturer keeps a copy of the name for the screens
        // that read it (invoice, expiry report...); keep it in step on rename.
        static::updated(function (Manufacturer $m) {
            if ($m->wasChanged('name')) {
                UniversalProduct::where('manufacturer_id', $m->id)->update(['manufacturer' => $m->name]);
            }
        });
    }

    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }

    /** Existing manufacturer for this name (any spelling), without creating one. */
    public static function findByName(?string $name): ?self
    {
        $name = self::cleanName($name);

        return $name === null ? null : static::where('slug', self::slugFor($name))->first();
    }

    public function universalProducts()
    {
        return $this->hasMany(UniversalProduct::class);
    }

    /** "  Cipla   Ltd " => "Cipla Ltd"; blank => null. */
    public static function cleanName(?string $name): ?string
    {
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name));

        return $name === '' ? null : $name;
    }

    /**
     * Same manufacturer = same slug, so case, spacing and punctuation don't
     * create duplicates ("Dr. Reddys" = "DR REDDYS" = "dr-reddys").
     */
    public static function slugFor(string $name): string
    {
        return Str::slug($name) ?: 'mfr-'.substr(md5(Str::lower($name)), 0, 10);
    }

    /** The manufacturer with this name, created if new. Null for a blank name. */
    public static function resolve(?string $name): ?self
    {
        $name = self::cleanName($name);
        if ($name === null) {
            return null;
        }

        return static::firstOrCreate(['slug' => self::slugFor($name)], ['name' => $name]);
    }
}
