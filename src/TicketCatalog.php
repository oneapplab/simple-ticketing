<?php

namespace Yeknava\SimpleTicketing;

final class TicketCatalog
{
    public static function entries(string $catalog): array
    {
        $translations = __("simple-ticketing::tickets.catalog.{$catalog}");
        $entries = config("simple-ticketing.{$catalog}");

        if (is_array($translations)) {
            foreach ($entries as $key => $entry) {
                if (isset($entry['label'], $translations[$entry['label']])) {
                    $entries[$key]['label'] = $translations[$entry['label']];
                }
            }
        }

        return $entries;
    }
}
