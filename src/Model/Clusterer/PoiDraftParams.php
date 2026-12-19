<?php

/**
 * This file is part of the package magicsunday/photo-memories.
 *
 * For the full copyright and license information, please read the
 * LICENSE file that was distributed with this source code.
 */

declare(strict_types=1);

namespace MagicSunday\Memories\Model\Clusterer;

/**
 * Adds the selected point-of-interest context to a draft without re-resolving its location.
 */
final class PoiDraftParams
{
    private function __construct()
    {
    }

    /**
     * @param array<string, mixed>                                                                                 $params
     * @param array{label: string, categoryKey: ?string, categoryValue: ?string, tags: array<string, string>}|null $poi
     *
     * @return array<string, mixed>
     */
    public static function append(array $params, ?array $poi): array
    {
        if ($poi === null) {
            return $params;
        }

        $params['poi_label'] = $poi['label'];

        if ($poi['categoryKey'] !== null) {
            $params['poi_category_key'] = $poi['categoryKey'];
        }

        if ($poi['categoryValue'] !== null) {
            $params['poi_category_value'] = $poi['categoryValue'];
        }

        if ($poi['tags'] !== []) {
            $params['poi_tags'] = $poi['tags'];
        }

        return $params;
    }
}
