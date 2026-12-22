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

    /**
     * How wide a photo is shown in its row, for the browser to choose the right file. The page stops growing at 1680px.
     *
     * @param  array<int, ProjectImage>  $row
     */
    public static function sizes(ProjectImage $photo, array $row): string
    {
        $share = $photo->image->aspect() / max(.1, array_sum(array_map(fn ($p) => $p->image->aspect(), $row)));

        return '(min-width: 1800px) '.round(1680 * $share).'px, (min-width: 600px) '.round(93 * $share).'vw, 100vw';
    }
}
