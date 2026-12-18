<?php

namespace Tests\Unit;

use App\Services\TelegramService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TelegramServiceHtmlEscapeTest extends TestCase
{
    public function test_blood_alert_escapes_html_special_characters(): void
    {
        config(['services.telegram.token' => 'test-token']);

        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true], 200),
        ]);

        $service = new TelegramService();
        $ok = $service->sendBloodAlert('12345', [
            'urgency' => 'emergency',
            'blood_group' => 'O+',
            'component' => 'Whole Blood',
            'hospital' => 'A&E <ICU> Hospital',
            'location' => 'Dhaka & Savar',
            'bags_needed' => 2,
            'needed_at' => 'Today',
            'request_url' => 'https://example.com/requests/1?a=1&b=2',
        ]);

        $this->assertTrue($ok);

        Http::assertSent(function ($request) {
            $text = (string) ($request['text'] ?? '');

            return str_contains($text, 'A&amp;E &lt;ICU&gt; Hospital')
                && str_contains($text, 'Dhaka &amp; Savar')
                && ! str_contains($text, '<ICU>');
        });
    }
}
