<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Service;

/** Decode bounded GEDCOM input and build its original line hierarchy. */
final class GedcomStructure
{
    public const MAX_BYTES = 8388608;
    private string $encoding = '';
    private array $nodes = [],
        $children = [],
        $roots = [],
        $xref = [];

    public function snapshot(): array
    {
        return [$this->encoding, $this->nodes, $this->children, $this->roots, $this->xref];
    }

    private function fail(string $code, int $line = 0): never
    {
        throw new Problem($code, 'The GEDCOM input cannot be interpreted safely.', 422, ['line' => $line]);
    }
    public function parse(string $bytes): void
    {
        if ($bytes === '' || strlen($bytes) > self::MAX_BYTES) {
            $this->fail('file_size');
        }
        $offset = 0;
        if (str_starts_with($bytes, "\xFF\xFE") || str_starts_with($bytes, "\xFE\xFF")) {
            $this->encoding = str_starts_with($bytes, "\xFF\xFE") ? 'UTF-16LE' : 'UTF-16BE';
            $offset = 2;
        } else {
            $this->encoding = 'UTF-8';
            if (str_starts_with($bytes, "\xEF\xBB\xBF")) {
                $offset = 3;
            }
        }
        $raw = substr($bytes, $offset);
        if (!mb_check_encoding($raw, $this->encoding)) {
            $this->fail('invalid_encoding');
        }
        $text = mb_convert_encoding($raw, 'UTF-8', $this->encoding);
        if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', $text)) {
            $this->fail('invalid_characters');
        }
        $lines = preg_split('/(\r\n|\r|\n)/', $text, -1, PREG_SPLIT_DELIM_CAPTURE);
        $stack = [];
        $parsed = [];
        $children = [];
        $roots = [];
        $xref = [];
        for ($i = 0, $ordinal = 1; $i < count($lines); $i += 2, $ordinal++) {
            $line = $lines[$i];
            if ($line === '' && $i === count($lines) - 1) {
                break;
            }
            if ($ordinal > 100000) {
                $this->fail('line_limit', $ordinal);
            }
            if (mb_strlen($line) > 16384) {
                $this->fail('line_length', $ordinal);
            }
            if (
                !preg_match('/^(0|[1-9][0-9]*) (?:(@[^@\s]+@) )?([A-Z_][A-Z0-9_]*)(?: (.*))?$/Du', $line, $m)
            ) {
                $this->fail('line_syntax', $ordinal);
            }
            $level = (int) $m[1];
            if ($level > 64 || ($level > 0 && !isset($stack[$level - 1]))) {
                $this->fail('level_jump', $ordinal);
            }
            $pointer = $m[2] ?? '';
            $tag = $m[3];
            $value = $m[4] ?? '';
            if ($pointer !== '' && ($level !== 0 || isset($xref[$pointer]))) {
                $this->fail('duplicate_or_nested_xref', $ordinal);
            }
            if ($pointer !== '') {
                $xref[$pointer] = $ordinal;
            }
            $parent = $level === 0 ? null : $stack[$level - 1];
            $parsed[$ordinal] = [
                'ordinal' => $ordinal,
                'parent' => $parent,
                'level' => $level,
                'tag' => $tag,
                'xref' => $pointer,
                'value' => $value,
                'byteOffset' => $offset,
                'classification' => 'UNMAPPED',
            ];
            if ($parent === null) {
                $roots[] = $ordinal;
            } else {
                $children[$parent][] = $ordinal;
            }
            foreach (array_keys($stack) as $depth) {
                if ($depth >= $level) {
                    unset($stack[$depth]);
                }
            }
            $stack[$level] = $ordinal;
            $offset += strlen(mb_convert_encoding($line . ($lines[$i + 1] ?? ''), $this->encoding, 'UTF-8'));
        }
        // Invalid grammar never exposes a fabricated partial hierarchy.
        $this->nodes = $parsed;
        $this->children = $children;
        $this->roots = $roots;
        $this->xref = $xref;
        if (!$roots || $parsed[$roots[0]]['tag'] !== 'HEAD' || $parsed[end($roots)]['tag'] !== 'TRLR') {
            $this->fail('header_trailer');
        }
        if (count($parsed) > 50000) {
            $this->fail('interpretation_budget');
        }
        if (count(array_filter($parsed, fn($n) => $n['level'] === 0 && $n['tag'] === 'INDI')) > 2000) {
            $this->fail('person_limit');
        }
    }
}
