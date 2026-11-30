<?php

namespace App\Enums;

enum DocumentKind: string
{
    case Pdf = 'pdf';
    case Image = 'image';
    case Word = 'word';
    case Excel = 'excel';
    case PowerPoint = 'powerpoint';
    case Other = 'other';

    public static function fromExtension(string $extension): self
    {
        return match (strtolower($extension)) {
            'pdf' => self::Pdf,
            'png', 'jpg', 'jpeg', 'webp', 'tif', 'tiff' => self::Image,
            'doc', 'docx', 'odt' => self::Word,
            'xls', 'xlsx', 'ods' => self::Excel,
            'ppt', 'pptx', 'odp' => self::PowerPoint,
            default => self::Other,
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
