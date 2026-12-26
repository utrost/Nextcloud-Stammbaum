<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Service;

/** Render an already authorized exchange projection. */
final class GedcomRenderer
{
    public static function date(array $d): string
    {
        $format = static function (string $v): string {
            if ($v === '') {
                return '';
            }
            $p = explode('-', $v);
            $months = ['JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN', 'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC'];
            return (isset($p[2]) ? (int) $p[2] . ' ' : '') .
                (isset($p[1]) ? $months[(int) $p[1] - 1] . ' ' : '') .
                $p[0];
        };
        if (($d['kind'] ?? '') === 'literal') {
            return '(' . str_replace(['(', ')'], ['[', ']'], $d['value']) . ')';
        }
        $v = $format($d['value'] ?? '');
        $end = $format($d['end'] ?? '');
        return match ($d['kind'] ?? 'exact') {
            'about' => 'ABT ' . $v,
            'before' => 'BEF ' . $v,
            'after' => 'AFT ' . $v,
            'calculated' => 'CAL ' . $v,
            'estimated' => 'EST ' . $v,
            'between' => ($v !== '' ? 'BET ' . $v : '') . ' AND ' . $end,
            'period' => ($v !== '' ? 'FROM ' . $v : '') . ($end !== '' ? ' TO ' . $end : ''),
            default => $v,
        };
    }
    private static function line(int $level, string $tag, string $value = ''): string
    {
        // Escape literal at signs and split UTF-8 without breaking code points or GEDCOM lines.
        $out = '';
        $first = true;
        foreach (explode("\n", str_replace(["\r\n", "\r"], "\n", $value)) as $part) {
            $chunks = mb_str_split(str_replace('@', '@@', $part), 50);
            if (!$chunks) {
                $chunks = [''];
            }
            foreach ($chunks as $i => $chunk) {
                $out .=
                    ($first ? $level : $level + 1) .
                    ' ' .
                    ($first ? $tag : ($i === 0 ? 'CONT' : 'CONC')) .
                    ($chunk !== '' ? ' ' . $chunk : '') .
                    "\r\n";
                $first = false;
            }
        }
        return $out;
    }
    public static function render(array $x): array
    {
        $ged =
            "0 HEAD\r\n1 SOUR NEXTCLOUD_STAMMBAUM\r\n1 GEDC\r\n2 VERS 5.5.1\r\n2 FORM LINEAGE-LINKED\r\n1 CHAR UTF-8\r\n1 SUBM @SUB1@\r\n0 @SUB1@ SUBM\r\n1 NAME Stammbaum export\r\n";
        $pid = [];
        $sid = [];
        $mid = [];
        $families = [];
        $links = [];
        foreach (array_keys($x['people']) as $i => $id) {
            $pid[$id] = 'I' . ($i + 1);
        }
        foreach (array_keys($x['sources']) as $i => $id) {
            $sid[$id] = 'S' . ($i + 1);
        }
        foreach (array_keys($x['media']) as $i => $id) {
            $mid[$id] = 'O' . ($i + 1);
        }
        foreach ($x['relations'] as $id => $r) {
            $fid = 'F' . (count($families) + 1);
            $a = $r['source_id'];
            $b = $r['target_id'];
            $family = "0 @$fid@ FAM\r\n";
            if ($r['kind'] === 'parent') {
                $tag = $x['people'][$a]['sex'] === 'female' ? 'WIFE' : 'HUSB';
                $family .= "1 $tag @{$pid[$a]}@\r\n1 CHIL @{$pid[$b]}@\r\n";
                $links[$a][] = "1 FAMS @$fid@\r\n";
                $ped = match ($r['parent_type']) {
                    'biological' => 'birth',
                    'adoptive' => 'adopted',
                    'foster' => 'foster',
                    default => null,
                };
                $links[$b][] = "1 FAMC @$fid@\r\n" . ($ped ? "2 PEDI $ped\r\n" : '');
                if (!$ped) {
                    $family .= self::line(1, 'NOTE', 'Parent relationship: ' . $r['parent_type']);
                }
            } else {
                $family .= "1 HUSB @{$pid[$a]}@\r\n1 WIFE @{$pid[$b]}@\r\n";
                $links[$a][] = "1 FAMS @$fid@\r\n";
                $links[$b][] = "1 FAMS @$fid@\r\n";
                // Standard spouse slots do not prove a partnership. This narrow
                // marker preserves the explicit edge in the native alpha.4 importer.
                $family .= "1 _STB_PARTNER Y\r\n";
            }
            $families[$id] = $family;
        }
        foreach ($x['people'] as $id => $p) {
            $ged .=
                "0 @{$pid[$id]}@ INDI\r\n" .
                self::line(
                    1,
                    'NAME',
                    str_replace('/', ' ', $p['givenName']) .
                        ' /' .
                        str_replace('/', ' ', $p['familyName']) .
                        '/',
                );
            $ged .=
                '1 SEX ' .
                match ($p['sex']) {
                    'female' => 'F',
                    'male' => 'M',
                    default => 'U',
                } .
                "\r\n";
            foreach (['birth' => 'BIRT', 'death' => 'DEAT'] as $key => $tag) {
                $date = $p[$key . 'Date'];
                $place = $p[$key . 'Place'];
                $updated = $p['updatedAt'];
                foreach ($x['records'] as $record) {
                    if (
                        ($record['vitalKind'] ?? '') === $key &&
                        $record['originId'] === $id &&
                        $record['updatedAt'] > $updated
                    ) {
                        $date = $record['date'];
                        $place = $record['place'];
                        $updated = $record['updatedAt'];
                    }
                }
                $d = self::date($date);
                if (
                    trim($d) !== '' ||
                    $place !== '' ||
                    ($key === 'death' && $p['livingStatus'] === 'deceased')
                ) {
                    $ged .=
                        "1 $tag\r\n" .
                        ($d !== '' ? self::line(2, 'DATE', $d) : '') .
                        ($place !== '' ? self::line(2, 'PLAC', $place) : '');
                }
            }
            foreach ($x['claims'] as $c) {
                if (
                    $c['person_id'] === $id &&
                    $c['kind'] === 'name' &&
                    !$c['preferred'] &&
                    ($c['activeAlternative'] ?? false)
                ) {
                    $name = json_decode($c['value_json'], true);
                    $ged .= self::line(1, 'NAME', $name['givenName'] . ' /' . $name['familyName'] . '/');
                }
            }
            if (!empty($p['biography'])) {
                $ged .= self::line(1, 'NOTE', $p['biography']);
            }
            foreach ($x['records'] as $r) {
                if (
                    isset($r['vitalKind']) ||
                    !in_array($id, array_column($r['participants'], 'personId'), true)
                ) {
                    continue;
                }
                if ($r['category'] === 'event') {
                    $tag = match ($r['type']) {
                        'baptism' => 'BAPM',
                        'burial' => 'BURI',
                        'occupation' => 'OCCU',
                        'residence' => 'RESI',
                        'census' => 'CENS',
                        'probate' => 'PROB',
                        'will' => 'WILL',
                        default => 'EVEN',
                    };
                    $ged .= "1 $tag\r\n" . self::line(2, 'TYPE', $r['title']);
                    if (!empty($r['date']['value']) || !empty($r['date']['end'])) {
                        $ged .= self::line(2, 'DATE', self::date($r['date']));
                    }
                    if (!empty($r['place'])) {
                        $ged .= self::line(2, 'PLAC', $r['place']);
                    }
                    if (!empty($r['text'])) {
                        $ged .= self::line(2, 'NOTE', $r['text']);
                    }
                } else {
                    $ged .= self::line(1, 'NOTE', $r['title'] . ': ' . ($r['text'] ?? ''));
                }
                foreach ($r['fields'] ?? [] as $field) {
                    $ged .= self::line(
                        1,
                        'NOTE',
                        $field['label'] . ': ' . $field['value'] . ' ' . $field['unit'],
                    );
                }
                foreach ($r['participants'] as $participant) {
                    if ($participant['personId'] === $id) {
                        $ged .= self::line(1, 'NOTE', 'Event role: ' . $participant['role']);
                    }
                }
            }
            foreach ($x['citations'] as $c) {
                $targets = array_unique(array_merge(...array_map(fn($t) => $t['personIds'], $c['targets'])));
                if (!in_array($id, $targets, true)) {
                    continue;
                }
                $ged .= "1 SOUR @{$sid[$c['sourceId']]}@\r\n";
                foreach (
                    ['locator' => 'PAGE', 'quotation' => 'TEXT', 'reasoning' => 'NOTE']
                    as $key => $tag
                ) {
                    if (!empty($c[$key])) {
                        $ged .=
                            ($tag === 'TEXT' ? "2 DATA\r\n" : '') .
                            self::line($tag === 'TEXT' ? 3 : 2, $tag, $c[$key]);
                    }
                }
                foreach (['documentDate', 'accessDate'] as $field) {
                    if (!empty($c[$field]['value']) || !empty($c[$field]['end'])) {
                        $ged .= self::line(2, 'NOTE', $field . ': ' . self::date($c[$field]));
                    }
                }
                foreach (['reliability', 'url'] as $field) {
                    if (!empty($c[$field])) {
                        $ged .= self::line(2, 'NOTE', $field . ': ' . $c[$field]);
                    }
                }
                foreach ($c['targets'] as $target) {
                    $ged .= self::line(
                        2,
                        'NOTE',
                        'Target: ' . $target['kind'] . ' · ' . $target['effect'] . ' · ' . $target['label'],
                    );
                }
            }
            foreach ($x['media'] as $mediaId => $v) {
                if (
                    in_array(
                        $id,
                        array_merge(
                            array_column($v['assignments'], 'personId'),
                            array_column($v['metadata']['people'], 'personId'),
                        ),
                        true,
                    )
                ) {
                    $ged .= "1 OBJE @{$mid[$mediaId]}@\r\n";
                }
            }
            foreach ($p['extensions'] ?? [] as [$tag, $value]) {
                $ged .= self::line(1, $tag, $value);
            }
            $ged .= implode('', $links[$id] ?? []);
        }
        $ged .= implode('', $families);
        foreach ($x['sources'] as $id => $s) {
            $ged .= "0 @{$sid[$id]}@ SOUR\r\n";
            foreach (
                ['title' => 'TITL', 'author' => 'AUTH', 'publication' => 'PUBL', 'description' => 'TEXT']
                as $key => $tag
            ) {
                if (!empty($s[$key])) {
                    $ged .= self::line(1, $tag, $s[$key]);
                }
            }
            foreach ($s['extensions'] ?? [] as [$tag, $value]) {
                $ged .= self::line(1, $tag, $value);
            }
            foreach (['repository', 'callNumber', 'url'] as $key) {
                if (!empty($s[$key])) {
                    $ged .= self::line(1, 'NOTE', $key . ': ' . $s[$key]);
                }
            }
        }
        foreach ($x['media'] as $id => $v) {
            $ext = match ($v['mime']) {
                'image/jpeg' => 'jpg',
                'image/png' => 'png',
                default => 'pdf',
            };
            $ged .=
                "0 @{$mid[$id]}@ OBJE\r\n1 FILE media/$id.$ext\r\n2 FORM $ext\r\n" .
                self::line(2, 'TITL', $v['title']);
            $m = $v['metadata'];
            foreach (['description', 'event', 'place', 'source', 'credit'] as $key) {
                if ($m[$key] !== '') {
                    $ged .= self::line(1, 'NOTE', $key . ': ' . $m[$key]);
                }
            }
            if ($m['date']['value'] !== '' || $m['date']['end'] !== '') {
                $ged .= self::line(1, 'NOTE', 'Subject date: ' . self::date($m['date']));
            }
            foreach ($m['people'] as $p) {
                $ged .= self::line(
                    1,
                    'NOTE',
                    $p['association'] .
                        ': ' .
                        ($p['name'] ?: 'Unidentified person') .
                        ($p['page'] !== '' ? ' (page ' . $p['page'] . ')' : ''),
                );
            }
        }
        return [
            'gedcom' => $ged . "0 TRLR\r\n",
            'report' => [
                'profile' => GedcomExport::PROFILE,
                'warnings' => GedcomExport::WARNINGS,
                'counts' => array_map('count', $x),
            ],
        ];
    }
}
