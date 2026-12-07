<?php

namespace App\Services;

use App\Models\Document;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Attachments live under private/ on the uploads volume, which nginx refuses to serve: the only way to a file is the
 * download endpoint and its permission check. Stored names are random and carry no extension.
 */
class DocumentStore
{
    private const DIRECTORY = 'private/documents';

    /** @param  array{style_id?: int, order_id?: int}  $owner */
    public function store(UploadedFile $file, string $kind, array $owner): Document
    {
        $path = $this->disk()->putFileAs(self::DIRECTORY, $file, Str::random(40));

        if ($path === false) {
            throw ValidationException::withMessages(['file' => 'The file could not be saved.']);
        }

        // The client's name is only ever shown and offered back: strip folders and control characters.
        $name = preg_replace('#[\x00-\x1F\x7F"\\\\/]+#', '_', $file->getClientOriginalName()) ?: 'file';

        return Document::query()->create([
            ...$owner,
            'kind' => $kind,
            'original_name' => mb_substr($name, -150),
            'path' => $path,
            'size' => (int) $file->getSize(),
        ]);
    }

    public function download(Document $document): StreamedResponse
    {
        abort_unless($this->disk()->exists($document->path), 404);

        $fallback = preg_replace('/[^A-Za-z0-9._-]+/', '_', $document->original_name);

        return $this->disk()->response($document->path, null, [
            'Content-Type' => 'application/octet-stream',
            'Content-Disposition' => "attachment; filename=\"{$fallback}\"; filename*=UTF-8''".rawurlencode($document->original_name),
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param  Collection<int, Document>  $documents */
    public function deleteAll(Collection $documents): void
    {
        foreach ($documents as $document) {
            $document->delete();
            $this->disk()->delete($document->path);
        }
    }

    private function disk(): FilesystemAdapter
    {
        /** @var FilesystemAdapter $disk */
        $disk = Storage::disk('uploads');

        return $disk;
    }
}
