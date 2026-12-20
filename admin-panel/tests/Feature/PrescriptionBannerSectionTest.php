<?php

namespace Tests\Feature;

use App\Models\HomeSection;
use App\Models\Service;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrescriptionBannerSectionTest extends TestCase
{
    use RefreshDatabase;

    private function section(array $overrides = []): HomeSection
    {
        Service::query()->firstOrCreate(
            ['slug' => 'pharmacy'],
            ['name' => 'Pharmacy', 'is_active' => true, 'sort_order' => 9],
        );

        return HomeSection::create(array_merge([
            'title' => 'Order medicines with a prescription',
            'subtitle' => 'Upload it and get quotes from nearby pharmacies',
            'service_type' => 'pharmacy',
            'section_type' => 'prescription_banner',
            'data_source' => 'manual',
            'display_order' => 1,
            'is_active' => true,
            'configuration' => [
                'badge_text' => 'FLAT 20% OFF',
                'button_text' => 'Upload prescription',
                'gradient_start' => '#0EA5A4',
                'gradient_end' => '#0F766E',
            ],
        ], $overrides));
    }

    private function banner(): ?array
    {
        $sections = $this->getJson('/api/home/sections?service_type=pharmacy')->assertOk()->json('data');
        $sections = is_array($sections) && isset($sections['sections']) ? $sections['sections'] : $sections;

        return collect($sections)->firstWhere('type', 'prescription_banner');
    }

    public function test_banner_is_exposed_with_admin_configured_copy(): void
    {
        $this->section();

        $banner = $this->banner();

        $this->assertNotNull($banner, 'prescription_banner section is returned for the pharmacy service');
        $this->assertSame('Order medicines with a prescription', $banner['title']);
        $this->assertSame('Upload it and get quotes from nearby pharmacies', $banner['subtitle']);
        $this->assertSame('Upload prescription', $banner['configuration']['button_text']);
        $this->assertSame('FLAT 20% OFF', $banner['configuration']['badge_text']);
        $this->assertSame('#0EA5A4', $banner['configuration']['gradient_start']);
    }

    public function test_banner_is_hidden_until_a_title_is_set_and_when_inactive(): void
    {
        $section = $this->section(['title' => '']);
        $this->assertNull($this->banner());

        $section->update(['title' => 'Upload prescription']);
        $this->assertNotNull($this->banner());

        $section->update(['is_active' => false]);
        $this->assertNull($this->banner());
    }

    public function test_banner_does_not_leak_into_other_services(): void
    {
        $this->section();
        Service::query()->firstOrCreate(['slug' => 'grocery'], ['name' => 'Grocery', 'is_active' => true, 'sort_order' => 1]);

        $sections = $this->getJson('/api/home/sections?service_type=grocery')->assertOk()->json('data');
        $sections = is_array($sections) && isset($sections['sections']) ? $sections['sections'] : $sections;

        $this->assertNull(collect($sections)->firstWhere('type', 'prescription_banner'));
    }
}
