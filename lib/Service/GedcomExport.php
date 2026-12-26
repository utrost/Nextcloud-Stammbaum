<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Service;
/** Current-state projection. Original import nodes are never replayed. */
final class GedcomExport
{
    public const PROFILE = 'nc-gedcom-551-export-alpha2';
    public const WARNINGS = [
        'GEDCOM is not a backup: history, access rules and application settings are omitted.',
        'Complex families are represented as separate family links; native partnership markers and citation effects may not survive other software.',
        'Media metadata is preserved as descriptive notes; crops and preferred portraits are not portable.',
        'Living status, other sex, structured details and competing assertions have limited portable equivalents.',
        'Only unchanged scalar root vendor extensions can be included with full privacy options; other extensions are omitted.',
        'The export ZIP can exceed the 32 MiB or 100-entry media-import limits; transferring its media may require splitting it into smaller packages.',
    ];
    public function __construct(private GedcomProjection $projection) {}

    public function project(string $tree, string $actor, array $options): array
    {
        return $this->projection->project($tree, $actor, $options);
    }

    public static function date(array $value): string
    {
        return GedcomRenderer::date($value);
    }

    public function render(array $projection): array
    {
        return GedcomRenderer::render($projection);
    }
}
