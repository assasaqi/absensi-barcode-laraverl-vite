<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class CalendarEvent extends Model
{
    /**
     * @var list<string>
     */
    protected $fillable = [
        'start_date',
        'end_date',
        'title',
        'category',
        'description',
        'source',
        'academic_year',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_date' => 'date:Y-m-d',
            'end_date' => 'date:Y-m-d',
        ];
    }

    /**
     * Batasi query ke agenda yang rentang tanggalnya beririsan.
     */
    public function scopeOverlapping(Builder $query, string $start, string $end): Builder
    {
        return $query
            ->where('start_date', '<=', $end)
            ->where('end_date', '>=', $start);
    }

    /**
     * Batasi query ke agenda yang berlaku pada tanggal tertentu.
     */
    public function scopeActiveOn(Builder $query, string $date): Builder
    {
        return $query->overlapping($date, $date);
    }
}
