<?php

namespace App\Support;

use App\Models\ProjectImage;
use Illuminate\Support\Collection;

/** Lays a gallery out in rows of equal height, so no photo is ever cropped. */
class PhotoRows
{
    /**
     * @param  Collection<int, ProjectImage>  $photos
     * @return array<int, array<int, ProjectImage>>
     */
    public static function make(Collection $photos): array
    {
        $rows = [];
        $row = [];
        $sum = 0.0;
        // Rows alternate between one large view and a group, which gives the page a rhythm.
        $target = 1.3;
        foreach ($photos->values() as $photo) {
            $row[] = $photo;
            $sum += $photo->image->aspect();
            if ($sum >= $target) {
                $rows[] = $row;
                $target = count($row) === 1 ? 2.4 : 1.3;
                [$row, $sum] = [[], 0.0];
            }
        }
        if ($row) {
            // A lone leftover would become a giant portrait. Put it with the row before it when that row is not full.
            $sum < 1.2 && $rows && count(end($rows)) < 3 ? array_push($rows[array_key_last($rows)], ...$row) : $rows[] = $row;
        }

        return $rows;
    }
}
