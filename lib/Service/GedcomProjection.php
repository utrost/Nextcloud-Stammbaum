<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Service;

/** Authorized current-state projection for exchange. */
final class GedcomProjection
{
    public function __construct(
        private Store $store,
        private Trees $trees,
        private People $people,
        private Records $records,
        private Evidence $evidence,
        private Media $media,
    ) {}
    private function eligible(array $r, array $o): bool
    {
        return ($r['visibility'] ?? 'members') === 'members' || $o['management'];
    }
    public function project(string $tree, string $actor, array $o): array
    {
        $m = $this->trees->access($tree, $actor);
        $people = [];
        $records = [];
        $media = [];
        $relations = [];
        $claims = [];
        $sources = [];
        $citations = [];
        foreach (
            $this->store->rows(
                'SELECT * FROM *PREFIX*stb_people WHERE tree_id = ? AND deleted = 0 ORDER BY id',
                [$tree],
            )
            as $r
        ) {
            if (!$this->eligible($r, $o) || (!Trees::management($m) && $r['visibility'] !== 'members')) {
                continue;
            }
            $p = $this->people->dto($r);
            if (!$o['living'] && $p['livingStatus'] !== 'deceased') {
                continue;
            }
            $people[$p['id']] = $p;
            if (count($people) > 2000) {
                throw new Problem('export_limit', 'Export exceeds the supported capacity.', 413);
            }
        }
        $allPeople = fn(array $ids) => !array_diff($ids, array_keys($people));
        foreach (
            $this->store->rows(
                'SELECT * FROM *PREFIX*stb_relations WHERE tree_id = ? AND active = 1 ORDER BY id',
                [$tree],
            )
            as $r
        ) {
            if ($allPeople([$r['source_id'], $r['target_id']])) {
                $relations[$r['id']] = $r;
            }
        }
        foreach (
            $this->store->rows('SELECT * FROM *PREFIX*stb_claims WHERE tree_id = ? ORDER BY created_at, id', [
                $tree,
            ])
            as $r
        ) {
            if (
                isset($people[$r['person_id']]) &&
                $this->eligible($r, $o) &&
                (Trees::management($m) || $r['visibility'] === 'members') &&
                $r['assessment'] !== 'rejected'
            ) {
                $claims[$r['id']] = $r;
            }
        }
        // A former preferred name is history, even if its assertion remains supported.
        // Imported alternatives that have never been preferred remain current alternatives.
        $historicalNames = [];
        foreach (
            $this->store->rows(
                "SELECT subject_id, data_json, visibility FROM *PREFIX*stb_history WHERE tree_id = ? AND action IN ('person_created', 'person_updated')",
                [$tree],
            )
            as $history
        ) {
            if (
                !$this->eligible($history, $o) ||
                (!Trees::management($m) && $history['visibility'] !== 'members') ||
                !isset($people[$history['subject_id']])
            ) {
                continue;
            }
            $data = json_decode($history['data_json'], true);
            if (isset($data['givenName'], $data['familyName'])) {
                $historicalNames[$history['subject_id']][
                    Store::json([$data['givenName'], $data['familyName']])
                ] = true;
            }
        }
        foreach ($claims as $id => &$claim) {
            $name = $claim['kind'] === 'name' ? json_decode($claim['value_json'], true) : null;
            $claim['activeAlternative'] =
                $name !== null &&
                !$claim['preferred'] &&
                !isset(
                    $historicalNames[$claim['person_id']][
                        Store::json([$name['givenName'], $name['familyName']])
                    ],
                );
            if (!$claim['preferred'] && !$claim['activeAlternative']) {
                unset($claims[$id]);
            }
        }
        unset($claim);
        foreach (
            $this->store->rows('SELECT id FROM *PREFIX*stb_records WHERE tree_id = ? ORDER BY id', [$tree])
            as $r
        ) {
            try {
                $v = $this->records->get($tree, $r['id'], $actor);
            } catch (Problem $e) {
                if ($e->status === 404) {
                    continue;
                }
                throw $e;
            }
            if (
                $this->eligible($v, $o) &&
                $allPeople(array_column($v['participants'], 'personId')) &&
                isset($people[$v['originId']])
            ) {
                $records[$v['id']] = $v;
            }
        }
        foreach (
            $this->store->rows(
                "SELECT id FROM *PREFIX*stb_media WHERE tree_id = ? AND status = 'ready' ORDER BY id",
                [$tree],
            )
            as $r
        ) {
            try {
                $v = $this->media->get($tree, $r['id'], $actor);
            } catch (Problem $e) {
                if ($e->status === 404) {
                    continue;
                }
                throw $e;
            }
            $ids = array_merge(
                array_column($v['assignments'], 'personId'),
                array_filter(array_column($v['metadata']['people'], 'personId')),
            );
            if (
                $this->eligible($v, $o) &&
                $allPeople($ids) &&
                (!$v['metadata']['eventId'] || isset($records[$v['metadata']['eventId']]))
            ) {
                $media[$v['id']] = $v;
            }
        }
        foreach (
            $this->store->rows('SELECT id FROM *PREFIX*stb_sources WHERE tree_id = ? ORDER BY id', [$tree])
            as $r
        ) {
            try {
                $source = $this->evidence->source($tree, $r['id'], $actor);
            } catch (Problem $e) {
                if ($e->status === 404) {
                    continue;
                }
                throw $e;
            }
            if ($this->eligible($source, $o)) {
                $sources[$source['id']] = $source;
            }
        }
        $contexts = [];
        foreach (
            $this->store->rows('SELECT * FROM *PREFIX*stb_contexts WHERE tree_id = ? ORDER BY id', [$tree])
            as $context
        ) {
            if (
                !$this->eligible($context, $o) ||
                (!Trees::management($m) && $context['visibility'] !== 'members')
            ) {
                continue;
            }
            $members = $this->store->rows(
                'SELECT person_id FROM *PREFIX*stb_context_people WHERE context_id = ?',
                [$context['id']],
            );
            if ($allPeople(array_column($members, 'person_id'))) {
                $contexts[$context['id']] = $context;
            }
        }
        foreach (
            $this->store->rows('SELECT id FROM *PREFIX*stb_citations WHERE tree_id = ? ORDER BY id', [$tree])
            as $r
        ) {
            try {
                $c = $this->evidence->citation($tree, $r['id'], $actor);
            } catch (Problem $e) {
                if ($e->status === 404) {
                    continue;
                }
                throw $e;
            }
            if (!$this->eligible($c, $o) || !$this->eligible($c['source'], $o)) {
                continue;
            }
            foreach ($c['targets'] as $target) {
                if (!$allPeople($target['personIds'])) {
                    continue 2;
                }
                $set = match ($target['kind']) {
                    'person' => $people,
                    'claim' => $claims,
                    'relation' => $relations,
                    'record' => $records,
                    'context' => $contexts,
                    default => [],
                };
                if (!isset($set[$target['targetId']])) {
                    continue 2;
                }
            }
            $citations[$c['id']] = $c;
            $sources[$c['sourceId']] = $c['source'];
        }
        // Import provenance identifies vital statements without relying on editable titles.
        $maps = $this->store->rows(
            'SELECT m.*, n.data_json AS node_json FROM *PREFIX*stb_import_maps m JOIN *PREFIX*stb_imports i ON i.id = m.run_id JOIN *PREFIX*stb_import_nodes n ON n.run_id = m.run_id AND n.ordinal = m.ordinal WHERE i.tree_id = ? ORDER BY m.ordinal',
            [$tree],
        );
        foreach ($maps as $map) {
            $node = json_decode($map['node_json'], true);
            if (
                $map['kind'] === 'record' &&
                isset($records[$map['object_id']]) &&
                in_array($node['tag'], ['BIRT', 'DEAT'], true)
            ) {
                $records[$map['object_id']]['vitalKind'] = $node['tag'] === 'BIRT' ? 'birth' : 'death';
            }
        }
        // Unchanged scalar root extensions only, never pointers, children or private partial output.
        if ($o['living'] && $o['management']) {
            $runs = [];
            foreach ($maps as $map) {
                $kind = $map['kind'];
                $id = $map['object_id'];
                $owner =
                    $kind === 'person'
                        ? $people[$id] ?? null
                        : ($kind === 'source'
                            ? $sources[$id] ?? null
                            : null);
                $root = json_decode($map['node_json'], true);
                if (!$owner || $owner['revision'] !== 1 || $root['level'] !== 0) {
                    continue;
                }
                if (
                    $kind === 'person' &&
                    array_filter(
                        $records,
                        fn($r) => in_array($id, array_column($r['participants'], 'personId'), true) &&
                            $r['revision'] !== 1,
                    )
                ) {
                    continue;
                }
                if (!isset($runs[$map['run_id']])) {
                    $nodes = $this->store->rows(
                        'SELECT data_json FROM *PREFIX*stb_import_nodes WHERE run_id = ? ORDER BY ordinal',
                        [$map['run_id']],
                    );
                    $runs[$map['run_id']] = array_map(fn($n) => json_decode($n['data_json'], true), $nodes);
                }
                $nodes = $runs[$map['run_id']];
                $parents = array_column($nodes, 'parent');
                foreach ($nodes as $node) {
                    if (
                        $node['parent'] !== $root['ordinal'] ||
                        !preg_match('/^_[A-Z0-9_]+$/D', $node['tag']) ||
                        str_contains($node['value'], '@') ||
                        in_array($node['ordinal'], $parents, true)
                    ) {
                        continue;
                    }
                    if ($kind === 'person') {
                        $people[$id]['extensions'][] = [$node['tag'], $node['value']];
                    } else {
                        $sources[$id]['extensions'][] = [$node['tag'], $node['value']];
                    }
                }
            }
        }
        $count =
            count($people) +
            count($records) +
            count($media) +
            count($relations) +
            count($claims) +
            count($sources) +
            count($citations);
        if ($count > 50000 || ($o['media'] && array_sum(array_column($media, 'size')) > 67108864)) {
            throw new Problem('export_limit', 'Export exceeds the supported capacity.', 413);
        }
        return compact('people', 'records', 'media', 'relations', 'claims', 'sources', 'citations');
    }
}
