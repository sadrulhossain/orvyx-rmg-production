<?php

use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('uploads');
    $this->f = orderFixtures();
});

function attach(object $test, string $url, UploadedFile $file): mixed
{
    return $test->post($url, ['kind' => 'tech_pack', 'file' => $file], ['Accept' => 'application/json']);
}

function pdf(string $name = 'tech pack.pdf'): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");
}

it('stores attachments privately and serves them only with permission', function () {
    actingAsRole('merchandiser', orderPermissions());
    $url = "/api/v1/styles/{$this->f['style']->id}/documents";

    $id = attach($this, $url, pdf())->assertCreated()->assertJsonPath('data.name', 'tech pack.pdf')->json('data.id');
    $path = Document::findOrFail($id)->path;

    expect($path)->toStartWith('private/documents/')->not->toContain('tech');
    Storage::disk('uploads')->assertExists($path);

    $this->get("/api/v1/documents/{$id}/download")->assertOk()->assertDownload('tech_pack.pdf');

    actingAsRole('nobody');
    $this->getJson("/api/v1/documents/{$id}/download")->assertForbidden();
    $this->deleteJson("/api/v1/documents/{$id}")->assertForbidden();
    attach($this, $url, pdf())->assertForbidden();

    actingAsRole('merchandiser', orderPermissions());
    $this->deleteJson("/api/v1/documents/{$id}")->assertNoContent();
    Storage::disk('uploads')->assertMissing($path);
});

it('refuses scripts, disguised files and oversized files', function () {
    actingAsRole('merchandiser', orderPermissions());
    $url = "/api/v1/styles/{$this->f['style']->id}/documents";

    attach($this, $url, UploadedFile::fake()->createWithContent('run.php', '<?php echo 1;'))->assertUnprocessable();

    // A real file: faked uploads report their type from the name, so they cannot test content sniffing.
    $disguised = tempnam(sys_get_temp_dir(), 'doc');
    file_put_contents($disguised, '<html><script>alert(1)</script></html>');
    attach($this, $url, new UploadedFile($disguised, 'page.pdf', 'application/pdf', null, true))->assertUnprocessable();

    attach($this, $url, UploadedFile::fake()->create('big.pdf', config('uploads.max_mb') * 1024 + 1, 'application/pdf'))->assertUnprocessable();
});

it('removes the files of a deleted draft order', function () {
    actingAsRole('merchandiser', orderPermissions());
    $order = makeOrder($this, $this->f, [[$this->f['red'], $this->f['m'], 5]]);
    $id = attach($this, "/api/v1/orders/{$order}/documents", pdf())->assertCreated()->json('data.id');
    $path = Document::findOrFail($id)->path;

    $this->deleteJson("/api/v1/orders/{$order}")->assertNoContent();

    Storage::disk('uploads')->assertMissing($path);
    expect(Document::count())->toBe(0);
});
