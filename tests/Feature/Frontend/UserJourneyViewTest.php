<?php

declare(strict_types=1);

namespace Tests\Feature\Frontend;

use App\Models\Measurement;
use App\Models\SizeStandard;
use Database\Seeders\SizeStandardSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class UserJourneyViewTest extends TestCase
{
    use RefreshDatabase;

    public function test_guidance_page_is_public_and_contains_manual_visual_guidance_with_youtube_video(): void
    {
        $response = $this->get(route('guidance'))
            ->assertOk()
            ->assertSee('How to Measure Your Nails')
            ->assertSee('a quick and easy guide to ensure your press on nails fit comfortably and look stunning')
            ->assertSee('>Video Tutorial</h2>', false)
            ->assertSee('aspect-video w-full overflow-hidden rounded-2xl', false)
            ->assertSee('src="https://www.youtube.com/embed/uzg8ZE37elI" title="LAVERIE SIZING GUIDE" loading="lazy"', false)
            ->assertSee('allowfullscreen', false)
            ->assertDontSee('data-guidance-video-placeholder', false)
            ->assertSeeInOrder(['Measure 1 — Measuring Tape', 'A1.webp', 'A2.webp', 'A3.webp', 'Measure 2 — Paper / Washi Tape & Ruler', 'B1.webp', 'B2.webp', 'B3.webp'])
            ->assertSee('data-guidance-image-grid="measure-1"', false)
            ->assertSee('data-guidance-image-grid="measure-2"', false)
            ->assertSee('aspect-[4/3]', false)
            ->assertSee('loading="lazy"', false)
            ->assertSee('Place the measuring tape horizontally across the widest part of your nail bed, following the natural curve of your nail. Avoid pulling the tape tight or flattening it against your nail. Record your measurements.')
            ->assertSee('Hold a piece of paper or washi tape against your nail bed, following the natural curvature of your nail without pulling it tight. Mark the two widest points of your nail with a pen, then use a ruler to measure the distance between the marks.')
            ->assertDontSee('Your perfect fit starts here')
            ->assertDontSee('Step one')
            ->assertDontSee('Step two')
            ->assertDontSee('<video', false)
            ->assertDontSee('tutorial-sizing.mp4', false)
            ->assertSeeInOrder(['B3.webp', '>Video Tutorial</h2>', 'data-guidance-video', 'Input Data'], false)
            ->assertSee('data-guidance-input-cta', false)
            ->assertSee('href="'.route('measurements.create').'"', false)
            ->assertDontSee('Mulai pengukuran')
            ->assertDontSee('Tiga langkah')
            ->assertDontSee('Persiapkan, ukur, lalu catat');

        preg_match_all('/<h2 class="([^"]+)">(?:Measure [12] — [^<]+|Video Tutorial)<\/h2>/', $response->getContent(), $headings);
        $this->assertCount(3, $headings[1]);
        $this->assertSame([$headings[1][0]], array_values(array_unique($headings[1])));
    }

    public function test_guidance_page_renders_the_measurement_methods_in_indonesian(): void
    {
        $this->withSession(['locale' => 'id'])
            ->get(route('guidance'))
            ->assertOk()
            ->assertSee('Pengukuran 1 — Pita Ukur')
            ->assertSee('Pengukuran 2 — Kertas / Washi Tape & Penggaris')
            ->assertSee('>Video Tutorial</h2>', false)
            ->assertSee('Letakkan pita ukur secara horizontal melintasi bagian terlebar dari dasar kuku Anda, mengikuti lengkungan alami kuku.')
            ->assertSee('Tempelkan selembar kertas atau washi tape pada dasar kuku Anda, mengikuti lengkungan alami kuku tanpa menariknya terlalu kencang.')
            ->assertSee('A1.webp')
            ->assertSee('B3.webp');
    }

    public function test_input_page_has_five_finger_fields_per_hand_and_scoped_toggle_hooks(): void
    {
        $response = $this->get(route('measurements.create'))
            ->assertOk()
            ->assertSee('Sizing')
            ->assertSee('enter the nail measurement in milimeters')
            ->assertSee('sizes of the fingernails on the right and left hands are different')
            ->assertDontSee('(thumb)')
            ->assertSee('← Back')
            ->assertSee('>Result<', false)
            ->assertDontSee('Find your perfect fit')
            ->assertSee('Thumb')
            ->assertSee('Index')
            ->assertSee('Middle')
            ->assertSee('Ring')
            ->assertSee('Pinky')
            ->assertDontSee('Wajib diisi lengkap untuk lima jari.')
            ->assertDontSee('Aktifkan untuk mengukur tangan kiri secara independen.')
            ->assertDontSee('Isi lengkap ketika toggle diaktifkan.')
            ->assertDontSee('Ukur bagian nail plate yang paling lebar.')
            ->assertSee('data-measurement-form', false)
            ->assertSee('data-hand-toggle', false)
            ->assertSee('data-left-hand-panel', false);

        foreach (['jempol', 'telunjuk', 'tengah', 'manis', 'kelingking'] as $finger) {
            $response
                ->assertSee('name="right_hand_data['.$finger.']"', false)
                ->assertSee('name="left_hand_data['.$finger.']"', false);
        }

        $this->withSession(['locale' => 'id'])->get(route('measurements.create'))
            ->assertOk()
            ->assertSee('Jempol')
            ->assertDontSee('>Jempol <em', false)
            ->assertDontSee('(jempol)')
            ->assertDontSee('(telunjuk)')
            ->assertDontSee('(tengah)')
            ->assertDontSee('(manis)')
            ->assertDontSee('(kelingking)');

        $response
            ->assertSee('min="0"', false)
            ->assertSee('max="25"', false)
            ->assertSee('step="0.1"', false);
    }

    public function test_invalid_browser_submission_redirects_back_to_the_input_page_with_errors(): void
    {
        $this->from(route('measurements.create'))
            ->post(route('measurements.store'), [
                'right_hand_data' => [
                    'jempol' => 25.1,
                ],
            ])
            ->assertRedirect(route('measurements.create'))
            ->assertSessionHasErrors([
                'right_hand_data.jempol',
                'right_hand_data.telunjuk',
            ]);
    }

    public function test_browser_submission_renders_result_with_inputs_scores_and_database_chart(): void
    {
        $this->seed(SizeStandardSeeder::class);
        SizeStandard::query()->where('size_name', 'L')->update([
            'size_name' => 'DB-LARGE',
            'jempol' => 17.2,
        ]);
        SizeStandard::query()->where('size_name', 'S')->update([
            'size_name' => 'INACTIVE-DB-SIZE',
            'is_active' => false,
        ]);

        $response = $this->post(route('measurements.store'), [
            'right_hand_data' => $this->hand(16.0, 11.5, 13.0, 12.0, 9.5),
            'left_hand_data' => $this->hand(14.0, 9.0, 11.0, 10.0, 8.0),
        ]);

        $measurement = Measurement::query()->sole();

        $response
            ->assertOk()
            ->assertViewIs('measurements.result')
            ->assertViewHas('measurement', fn (Measurement $viewMeasurement): bool => $viewMeasurement->is($measurement))
            ->assertViewHas('sizeStandards', fn ($standards): bool => $standards->contains('size_name', 'DB-LARGE'))
            ->assertSee('Sizing')
            ->assertSee('measurement successful')
            ->assertSee('recommendation')
            ->assertSeeInOrder(['Thumb', 'Index', 'Middle', 'Ring', 'Pinky'])
            ->assertSee('Size Chart')
            ->assertSee('re-measure')
            ->assertSee('100.00%')
            ->assertSee('16.0 mm')
            ->assertSee('DB-LARGE')
            ->assertDontSee('INACTIVE-DB-SIZE')
            ->assertDontSee('consult here');
    }

    public function test_custom_result_prominently_displays_whatsapp_consultation_cta(): void
    {
        $this->seed(SizeStandardSeeder::class);

        $this->post(route('measurements.store'), [
            'right_hand_data' => $this->hand(25.0, 25.0, 25.0, 25.0, 25.0),
        ])
            ->assertOk()
            ->assertSee('Custom')
            ->assertSee('Custom size detected')
            ->assertSee('The measurement difference is outside standard tolerances. Consult your results before selecting press-on nails.')
            ->assertSee('consult here')
            ->assertSee('https://wa.me/', false);
    }

    public function test_json_submission_contract_remains_unchanged(): void
    {
        $this->seed(SizeStandardSeeder::class);

        $this->postJson(route('measurements.store'), [
            'right_hand_data' => $this->hand(14.0, 10.0, 11.0, 10.0, 8.0),
        ])
            ->assertCreated()
            ->assertJsonPath('data.classified_size_right', 'XS');
    }

    /**
     * @return array{jempol: float, telunjuk: float, tengah: float, manis: float, kelingking: float}
     */
    private function hand(float $jempol, float $telunjuk, float $tengah, float $manis, float $kelingking): array
    {
        return compact('jempol', 'telunjuk', 'tengah', 'manis', 'kelingking');
    }
}
