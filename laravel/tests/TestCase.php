<?php

namespace Tests;

use Database\Seeders\BaseContentSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

abstract class TestCase extends BaseTestCase
{
    use MakesContent, RefreshDatabase;

    protected string $seeder = BaseContentSeeder::class;

    protected bool $seed = true;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        config(['redecor.backup_dir' => sys_get_temp_dir().'/rd-backups-'.getmypid()]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory(sys_get_temp_dir().'/rd-backups-'.getmypid());
        parent::tearDown();
    }
}
