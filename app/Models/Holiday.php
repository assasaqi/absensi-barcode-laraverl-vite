<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Holiday extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'date',
        'end_date',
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
            'end_date' => 'date:Y-m-d',
            'is_national' => 'boolean',
        ];
    }

    /**
     * Batasi query ke hari libur yang rentang tanggalnya beririsan.
     */
    public function scopeOverlapping(Builder $query, string $start, string $end): Builder
    {
        return $query
            ->where('date', '<=', $end)
            ->where(function (Builder $query) use ($start): void {
                $query->where('end_date', '>=', $start)
                    ->orWhere(function (Builder $query) use ($start): void {
                        $query->whereNull('end_date')->where('date', '>=', $start);
                    });
            });
    }

    /**
     * Batasi query ke hari libur yang berlaku pada tanggal tertentu.
     */
    public function scopeActiveOn(Builder $query, string $date): Builder
    {
        return $query->overlapping($date, $date);
    }
}
