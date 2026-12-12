<?php

namespace Tests\Unit;

use App\Services\DinasFileAvailability;
use Tests\TestCase;

// No database: files are made under storage/framework/testing and removed afterwards.
class DinasFileAvailabilityTest extends TestCase
{
    private string $dir = '';

    protected function setUp(): void
    {
        parent::setUp();
        // files live under FILE_STORAGE_PATH (App\Support\FileStorage); here: the storage folder of the app
        config(['file_storage.root' => storage_path(), 'file_storage.other_root' => '']);
        $this->dir = storage_path('framework/testing/dinas_file_availability_'.uniqid());
        mkdir($this->dir, 0777, true);
        file_put_contents($this->dir.'/ticket.pdf', '%PDF-1.4');
    }

    protected function tearDown(): void
    {
        @unlink($this->dir.'/ticket.pdf');
        @rmdir($this->dir);
        parent::tearDown();
    }

    public function test_a_file_inside_storage_is_available(): void
    {
        $relative = 'framework/testing/'.basename($this->dir).'/ticket.pdf';

        $this->assertTrue((new DinasFileAvailability)->exists($relative));
        $this->assertSame(realpath($this->dir.'/ticket.pdf'), (new DinasFileAvailability)->resolve($relative));
    }

    public function test_a_listed_file_that_is_gone_is_not_available(): void
    {
        $this->assertFalse((new DinasFileAvailability)->exists('booked_dinas_transport_file/DNS/2026/11/00012/400/gone.pdf'));
    }

    public function test_paths_outside_the_storage_folders_are_refused(): void
    {
        $service = new DinasFileAvailability;

        $this->assertFalse($service->exists(''));
        $this->assertFalse($service->exists("a\0b.pdf"));
        $this->assertFalse($service->exists('../../composer.json'));
        $this->assertFalse($service->exists(base_path('composer.json')));
    }

    public function test_mime_type_comes_from_the_extension(): void
    {
        $service = new DinasFileAvailability;

        $this->assertSame('application/pdf', $service->mime_type('Ticket.PDF'));
        $this->assertSame('image/jpeg', $service->mime_type('boarding.jpeg'));
        $this->assertSame('application/octet-stream', $service->mime_type('00012_1'));
    }
}
