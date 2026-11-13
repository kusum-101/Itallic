<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

class State extends Model
{
    public $timestamps = false;

    // All states for a dropdown. States never change, so the list is cached for good
    public static function list()
    {
        return self::cached('states', function () {
            return self::orderBy('name')->get(['id', 'name']);
        });
    }

    /**
     * Cache a dropdown list for good, but never an empty one: an empty list
     * means the data isn't seeded yet, so it's read again next time.
     * Used by District and City too.
     *
     * Only plain arrays go in the cache, never Eloquent objects: the cache
     * refuses to unserialize objects, so they would come back broken.
     */
    public static function cached($key, $query)
    {
        $rows = Cache::get($key);

        // Anything that isn't a non-empty array (nothing yet, or an old
        // broken entry holding objects) is read again from the database
        if (! is_array($rows) || empty($rows)) {
            $rows = $query()->map(fn ($row) => $row->only(['id', 'name']))->all();

            if (! empty($rows)) {
                Cache::forever($key, $rows);
            }
        }

        return collect($rows)->map(fn ($row) => (object) $row);
    }

    // The districts in this state
    public function districts()
    {
        return $this->hasMany(District::class);
    }
}
