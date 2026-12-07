<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiAssistantSourceChunk extends Model
{
    public $timestamps = false;

    protected $hidden = ['content'];

    protected function casts(): array
    {
        return ['content' => 'encrypted', 'page' => 'integer'];
    }
}
