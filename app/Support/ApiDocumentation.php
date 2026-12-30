<?php

namespace App\Support;

use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/**
 * The API guide for people, resources/docs/api.md, turned into HTML. The panel
 * page and the PDF both come from here, so the two can never say different
 * things. Types and wire details stay in the OpenAPI contract.
 */
class ApiDocumentation
{
    /** Raised by hand with every change of the guide; a file time changes on deploy. */
    private const UPDATED_AT = '30.12.2026';

    /** @param  list<array{id: string, title: string}>  $sections */
    private function __construct(
        public readonly string $html,
        public readonly array $sections,
        public readonly string $contractVersion,
        public readonly string $updatedAt,
    ) {}

    public static function load(): self
    {
        $path = resource_path('docs/api.md');
        $sections = [];

        $html = preg_replace_callback('#<h2>(.*?)</h2>#s', function (array $match) use (&$sections): string {
            $title = html_entity_decode(strip_tags($match[1]));
            $id = Str::slug($title);
            $sections[] = ['id' => $id, 'title' => $title];

            return '<h2 id="'.$id.'">'.count($sections).'. '.$match[1].'</h2>';
        }, Str::markdown(File::get($path), ['html_input' => 'escape', 'allow_unsafe_links' => false]));

        preg_match('/^  version: (\S+)$/m', File::get(base_path('docs/OpenAPI/openapi.yaml')), $version);

        return new self($html, $sections, $version[1] ?? '', self::UPDATED_AT);
    }
}
