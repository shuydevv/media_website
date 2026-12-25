<?php

namespace Tests\Feature;

use App\Jobs\Telegram\SendInboundLead;
use App\Models\InboundLead;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Tests\TestCase;

/** /rep и документы: то, что ЮKassa проверяет на сайте. */
class RepPageTest extends TestCase
{
    use DatabaseTransactions;

    public function test_old_address_redirects(): void
    {
        $this->get('/repetitor?utm_source=vk')->assertStatus(301)->assertRedirect('/rep?utm_source=vk');
    }

    public function test_page_has_requisites_documents_and_no_dead_consent_links(): void
    {
        $this->get('/rep')->assertOk()
            ->assertSee('ИНН '.config('legal.inn'))
            ->assertSee('tel:+79958464952', false)
            ->assertSee('mailto:info@p-ege.ru', false)
            ->assertSee(route('rep.offer'))
            ->assertSee(route('rep.privacy'))
            ->assertSee(route('rep.consent'))
            ->assertDontSee('.html"', false);
    }

    public function test_documents_open_and_show_contacts_when_filled(): void
    {
        config(['legal.phone' => '+7 999 000-00-00', 'legal.email' => 'test@example.com']);

        foreach (['offer', 'privacy', 'consent', 'ads'] as $doc) {
            $this->get("/rep/$doc")->assertOk()
                ->assertSee((['offer' => 'Исполнитель', 'ads' => 'Отправитель'][$doc] ?? 'Оператор').': '.config('legal.name'))
                ->assertSee(config('legal.inn'))
                ->assertSee('tel:+79990000000', false)
                ->assertSee('mailto:test@example.com', false)
                ->assertDontSee('.html"', false);
        }
    }

    public function test_every_local_file_on_page_exists(): void
    {
        preg_match_all('~["\'(](/(?:img|video|fonts)/rep/[^"\')]+)~', $this->get('/rep')->getContent(), $m);

        $this->assertNotEmpty($m[1]);
        foreach (array_unique($m[1]) as $file) {
            $this->assertFileExists(public_path($file));
        }
    }

    public function test_lead_is_saved_and_queued(): void
    {
        Bus::fake();

        $this->post('/rep/lead', [
            'name' => 'Класс: 11 класс', 'contact_method' => 'Max',
            'contact' => '+7 (999) 000-00-01', 'source' => 'Попап — запись',
        ])->assertRedirect(route('rep.thanks'));

        $lead = InboundLead::where('contact', '+7 (999) 000-00-01')->sole();
        $this->assertSame(['rep', 'Max', 'Попап — запись'], [$lead->site, $lead->method, $lead->form]);
        Bus::assertDispatched(SendInboundLead::class);
        $this->get('/rep/thanks')->assertOk();
    }

    public function test_bot_and_empty_leads_are_not_saved(): void
    {
        Bus::fake();

        $this->post('/rep/lead', ['name' => 'x', 'contact' => 'y', 'website' => 'spam'])->assertRedirect(route('rep.thanks'));
        $this->post('/rep/lead', ['name' => 'x'])->assertSessionHasErrors('contact');
        Bus::assertNothingDispatched();
    }
}
