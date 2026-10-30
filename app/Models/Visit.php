<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Visit extends Model
{
    protected $fillable = ['visitor_token', 'visited_date', 'user_agent'];

    protected function casts(): array
    {
        return [
            'visited_date' => 'date',
        ];
    }
}