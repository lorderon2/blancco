<?php

namespace App\Models;

use App\Domain\Installations\ImageName;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;

class Image extends Model
{
    protected $table = 'images';

    protected $guarded = ['id'];

    protected function name(): Attribute
    {
        return Attribute::make(set: fn (string $name): string => ImageName::withWimExtension($name));
    }

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
