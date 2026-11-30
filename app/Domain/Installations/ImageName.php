<?php

namespace App\Domain\Installations;

final class ImageName
{
    public static function withWimExtension(string $name): string
    {
        return str_ends_with(strtolower($name), '.wim')
            ? substr($name, 0, -4).'.wim'
            : $name.'.wim';
    }
}
