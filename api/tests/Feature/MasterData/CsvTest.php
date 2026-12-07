<?php

use App\Models\Buyer;
use App\Models\Material;
use Database\Seeders\MasterDataModuleSeeder;
use Illuminate\Http\UploadedFile;

function csvFile(string $contents): UploadedFile
{
    return UploadedFile::fake()->createWithContent('import.csv', $contents);
}

function importCsv(object $test, string $route, string $contents): mixed
{
    return $test->post("/api/v1/{$route}/import", ['file' => csvFile($contents)], ['Accept' => 'application/json']);
}

it('protects export and import', function () {
    $this->getJson('/api/v1/buyers/export')->assertUnauthorized();

    actingAsRole('nobody');
    $this->getJson('/api/v1/buyers/export')->assertForbidden();
    importCsv($this, 'buyers', "code,name\nA,Acme\n")->assertForbidden();

    // Import creates and updates, so it needs both.
    actingAsRole('creator', ['buyers.create']);
    importCsv($this, 'buyers', "code,name\nA,Acme\n")->assertForbidden();
});

it('creates and updates by code, keeping columns the file does not have', function () {
    actingAsRole('manager', ['buyers.create', 'buyers.update']);
    Buyer::create(['code' => 'ACME', 'name' => 'Acme', 'country' => 'Sweden']);

    importCsv($this, 'buyers', "\u{FEFF}Code,Name\nacme,Acme AB\n\nbeta,\"Beta, Inc\"\n")
        ->assertOk()->assertJsonPath('data', ['created' => 1, 'updated' => 1]);

    expect(Buyer::where('code', 'ACME')->first()->only(['name', 'country']))->toBe(['name' => 'Acme AB', 'country' => 'Sweden'])
        ->and(Buyer::where('code', 'BETA')->value('name'))->toBe('Beta, Inc');
});

it('saves nothing when any row is wrong, and names the rows', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('manager', ['materials.create', 'materials.update']);

    $details = importCsv($this, 'materials', implode("\n", [
        'code,name,category_code,unit_code,wastage_percent',
        'F1,Poplin,FABRIC,m,3',
        'F2,Twill,NOPE,m,3',
        'F1,Again,FABRIC,m,3',
        'F3,Denim,FABRIC,m,abc',
    ]))->assertUnprocessable()->json('error.details');

    expect(array_keys($details))->toBe(['row 3', 'row 4', 'row 5'])
        ->and($details['row 3'][0])->toContain('category_code')
        ->and(Material::count())->toBe(0);
});

it('rejects a file with unknown columns, no rows or the wrong encoding', function (string $contents) {
    actingAsRole('manager', ['buyers.create', 'buyers.update']);

    importCsv($this, 'buyers', $contents)->assertUnprocessable()->assertJsonStructure(['error' => ['details' => ['file']]]);
})->with([
    'unknown column' => "code,nmae\nA,Acme\n",
    'no code column' => "name\nAcme\n",
    'header only' => "code,name\n",
    'not UTF-8' => "code,name\nA,Caf\xE9\n",
    'short row' => "code,name,country\nA,Acme\n",
]);

it('exports a file that imports back, with formulas defused', function () {
    $this->seed(MasterDataModuleSeeder::class);
    actingAsRole('manager', ['materials.view', 'materials.create', 'materials.update']);
    importCsv($this, 'materials', "code,name,category_code,unit_code,specification\nT1,=SUM(A1),THREAD,cone,-5 count\n")->assertOk();

    $csv = $this->get('/api/v1/materials/export')->assertOk()->assertDownload('materials.csv')->streamedContent();

    expect($csv)->toStartWith("\u{FEFF}code,name,category_code,unit_code")
        ->toContain("'=SUM(A1)")->toContain("'-5 count");

    importCsv($this, 'materials', $csv)->assertOk()->assertJsonPath('data', ['created' => 0, 'updated' => 0]);
    expect(Material::first()->name)->toBe('=SUM(A1)');
});
