<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'date',
        'name',
        'description',
        'is_national',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date:Y-m-d',
            'is_national' => 'boolean',
        ];
    }
}
