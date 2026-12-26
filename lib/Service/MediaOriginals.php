<?php
declare(strict_types=1);
namespace OCA\Stammbaum\Service;

use OCP\Files\{IAppData, NotFoundException};
use OCP\Files\SimpleFS\ISimpleFolder;

/** Storage for media originals. Media remains responsible for authorization and publication. */
final class MediaOriginals
{
    public const QUOTA = 1073741824;

    public function __construct(private Store $store, private IAppData $appData) {}

    /** Reserve capacity and attachment inside the caller's guarded receipt transaction. */
    public function reserve(
        string $tree,
        string $actor,
        array $f,
        string $title,
        string $visibility,
        string $person,
        int $memberRevision,
    ): string {
        $used =
            (int) ($this->store->one('SELECT COALESCE(SUM(size),0) AS total FROM *PREFIX*stb_media')[
                'total'
            ] ?? 0);
        if ($used + $f['size'] > self::QUOTA) {
            throw new Problem(
                'media_quota',
                'The installation’s 1 GiB original-media allowance is full.',
                507,
            );
        }
        $id = Store::id();
        $this->store->insert('stb_media', [
            'id' => $id,
            'tree_id' => $tree,
            'original_name' => $f['name'],
            'title' => $title,
            'mime' => $f['mime'],
            'sha256' => $f['sha256'],
            'file_key' => $id,
            'visibility' => $visibility,
            'status' => 'pending',
            'actor_id' => $actor,
            'actor_revision' => $memberRevision,
            'size' => $f['size'],
            'created_at' => time(),
            'updated_at' => time(),
            'revision' => 1,
            'width' => $f['width'],
            'height' => $f['height'],
        ]);
        if ($person !== '') {
            $this->store->insert('stb_media_people', [
                'id' => Store::id(),
                'media_id' => $id,
                'person_id' => $person,
                'purpose' => 'attachment',
                'crop_json' => Store::json([
                    'x' => 0,
                    'y' => 0,
                    'width' => 1,
                    'height' => 1,
                    'space' => 'oriented',
                ]),
                'preferred' => 0,
            ]);
        }
        return $id;
    }

    public function persist(array $r, string $bytes): void
    {
        $folder = $this->folder();
        $stored = $folder->fileExists($r['file_key'])
            ? $folder->getFile($r['file_key'])
            : $folder->newFile($r['file_key']);
        $stored->putContent($bytes);
        if (!hash_equals($r['sha256'], hash('sha256', $stored->getContent()))) {
            throw new Problem(
                'original_mismatch',
                'Original verification failed; the media has not been published.',
                500,
            );
        }
    }

    public function bytes(array $row): string
    {
        $bytes = $this->folder()->getFile($row['file_key'])->getContent();
        if (!hash_equals($row['sha256'], hash('sha256', $bytes))) {
            throw new Problem('original_mismatch', 'The stored original failed its integrity check.', 500);
        }
        return $bytes;
    }

    private function folder(): ISimpleFolder
    {
        try {
            return $this->appData->getFolder('originals');
        } catch (NotFoundException) {
            return $this->appData->newFolder('originals');
        }
    }
}
