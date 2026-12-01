<?php

namespace Tests\Feature;

use App\Models\ActivityLog;
use App\Models\CreatorApplication;
use App\Models\NewsletterSubscription;
use App\Models\StrategyCall;
use App\Models\User;
use App\Models\VisitorTraffic;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Tests\TestCase;

class SafeOutputTest extends TestCase
{
    use RefreshDatabase;

    public function test_submitted_names_answers_and_staff_notes_render_as_plain_text(): void
    {
        $name = 'A writer called "Sample" <em>Name</em>';
        $details = 'A literal <em>brief detail</em> & context.';
        $notes = 'Leave the literal <em>staff note</em> as text.';
        $handle = '@fixture<em>handle</em>';
        $niche = 'A literal <em>creator specialty</em> & context.';
        $inquiry = $this->inquiry(['name' => $name, 'details' => $details]);
        $application = $this->application(['name' => $name, 'handle' => $handle, 'niche' => $niche]);

        $this->post('/contact', $inquiry)->assertRedirect('/contact');
        $this->post('/creators', $application)->assertRedirect('/creators');
        $call = StrategyCall::query()->where('email', $inquiry['email'])->sole();
        $creator = CreatorApplication::query()->where('email', $application['email'])->sole();
        $this->assertSame($details, $call->details);
        $this->assertSame($handle, $creator->handle);

        $this->actingAsInPortal(User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']));
        $this->patch(route('admin.strategy-calls.update', $call), ['status' => 'reviewed', 'notes' => $notes])->assertRedirect();
        $this->patch(route('admin.creators.update', $creator), ['status' => 'accepted', 'notes' => $notes])->assertRedirect();

        $this->get(route('admin.strategy-calls.index'))->assertOk()->assertSee($name)->assertDontSee($name, false);
        $this->get(route('admin.strategy-calls.show', $call))->assertOk()
            ->assertSee($details)->assertDontSee($details, false)
            ->assertSee($notes)->assertDontSee($notes, false);
        $this->get(route('admin.creators.index'))->assertOk()->assertSee($name)->assertDontSee($name, false);
        $this->get(route('admin.creators.show', $creator))->assertOk()
            ->assertSee($handle)->assertDontSee($handle, false)
            ->assertSee($niche)->assertDontSee($niche, false)
            ->assertSee($notes)->assertDontSee($notes, false);
    }

    public function test_saved_note_previews_render_allowed_formatting_and_exclude_raw_markup_and_unapproved_links(): void
    {
        $notes = <<<'MARKDOWN'
            **Preview emphasis** and [Approved link](https://resources.example.test/reference).

            <span data-output-fixture="raw">Literal raw markup</span>

            [Unsupported link](fixture-protocol:reference)
            MARKDOWN;
        $call = StrategyCall::query()->create($this->inquiry(['notes' => $notes]));
        $creator = CreatorApplication::query()->create($this->application(['notes' => $notes]));
        $this->actingAsInPortal(User::factory()->create(['role' => User::ROLE_EDITOR, 'status' => 'active']));

        foreach ([route('admin.strategy-calls.show', $call), route('admin.creators.show', $creator)] as $url) {
            $response = $this->get($url)->assertOk()->assertSee($notes);
            $document = new DOMDocument;
            $document->loadHTML($response->getContent(), LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
            $xpath = new DOMXPath($document);
            $previews = $xpath->query('//*[@data-saved-notes-preview]');
            $this->assertCount(1, $previews);
            $preview = $previews->item(0);

            $this->assertCount(1, $xpath->query('.//strong[normalize-space(.)="Preview emphasis"]', $preview));
            $this->assertCount(1, $xpath->query('.//a[@href="https://resources.example.test/reference"]', $preview));
            $this->assertCount(0, $xpath->query('.//*[@data-output-fixture]', $preview));
            $this->assertCount(0, $xpath->query('.//a[starts-with(@href,"fixture-protocol:")]', $preview));
        }
    }

    public function test_newsletter_confirmations_do_not_echo_the_subscriber_address(): void
    {
        $address = 'newsletter.fixture@example.test';
        $confirmation = 'Successfully subscribed to Famewoven Insights.';

        $this->postJson('/subscribe', ['email' => $address])->assertOk()
            ->assertExactJson(['success' => true, 'message' => $confirmation])
            ->assertDontSee($address, false);
        $this->from('/')->post('/subscribe', ['email' => $address])->assertRedirect('/')
            ->assertSessionHas('newsletter_success', $confirmation);
        $this->get('/')->assertOk()->assertDontSee($address, false);
        $this->assertDatabaseHas('newsletter_subscriptions', ['email' => $address, 'status' => 'subscribed']);
    }

    public function test_strategy_call_csv_preserves_cells_and_neutralizes_formula_like_text(): void
    {
        $call = StrategyCall::query()->create($this->inquiry([
            'name' => '=Literal name',
            'company_name' => 'Studio, "Quoted"',
            'phone' => '+15550101010',
            'goal' => '＋Literal goal',
            'notes' => "\t@Literal first line\nSecond line, with \"quotes\"",
        ]));
        $row = $this->csvRow('admin.strategy-calls.export', $call->id);

        $this->assertSame("'=Literal name", $row['Name']);
        $this->assertSame('Studio, "Quoted"', $row['Company']);
        $this->assertSame("'+15550101010", $row['Phone']);
        $this->assertSame("'＋Literal goal", $row['Goal']);
        $this->assertSame("'\t@Literal first line\nSecond line, with \"quotes\"", $row['Notes']);
        $this->assertSame($call->email, $row['Email']);
        $this->assertSame($call->budget, $row['Budget']);
    }

    public function test_creator_csv_preserves_ordinary_fields_and_neutralizes_handles_and_hidden_prefixes(): void
    {
        $notes = "\u{FEFF}-Literal note";
        $creator = CreatorApplication::query()->create($this->application([
            'handle' => '@fixture.creator',
            'audience_size' => '04000',
            'notes' => $notes,
        ]));
        $row = $this->csvRow('admin.creators.export', $creator->id);

        $this->assertSame("'@fixture.creator", $row['Handle']);
        $this->assertSame("'".$notes, $row['Notes']);
        $this->assertSame('04000', $row['Audience Size']);
        $this->assertSame($creator->name, $row['Name']);
        $this->assertSame($creator->platform, $row['Platform']);
    }

    public function test_subscriber_csv_treats_the_address_as_text(): void
    {
        $subscriber = NewsletterSubscription::query()->create([
            'email' => '+subscriber@example.test',
            'ip_address' => '192.0.2.24',
            'status' => 'subscribed',
        ]);
        $row = $this->csvRow('admin.subscribers.export', $subscriber->id);

        $this->assertSame("'+subscriber@example.test", $row['Email']);
        $this->assertSame('192.0.2.24', $row['IP Address']);
        $this->assertSame('subscribed', $row['Status']);
    }

    public function test_audit_csv_neutralizes_user_supplied_text_without_altering_ordinary_payloads(): void
    {
        $actor = User::factory()->create(['name' => '-Literal actor', 'role' => User::ROLE_VIEWER]);
        $properties = ['label' => 'A comma, and "quotes"'];
        $log = ActivityLog::query()->create([
            'user_id' => $actor->id,
            'event' => 'fixture.audit',
            'description' => '=Literal audit text',
            'user_agent' => "\rLiteral client detail",
            'properties' => $properties,
            'created_at' => now(),
        ]);
        $row = $this->csvRow('admin.logs.activity.export', $log->id);

        $this->assertSame("'=Literal audit text", $row['Description']);
        $this->assertSame("'-Literal actor ({$actor->email})", $row['User']);
        $this->assertSame("'\rLiteral client detail", $row['User Agent']);
        $this->assertSame('fixture.audit', $row['Event']);
        $this->assertSame($properties, json_decode($row['Payload'], true, flags: JSON_THROW_ON_ERROR));
    }

    public function test_traffic_csv_neutralizes_textual_metadata_and_preserves_the_numeric_status(): void
    {
        $traffic = VisitorTraffic::query()->create([
            'visitor_id' => '=Literal visitor identifier',
            'path' => '/contact',
            'url' => 'https://workspace.example.test/contact?details=one,two',
            'referer' => '＠Literal referrer',
            'ip_address' => '192.0.2.24',
            'status_code' => 204,
            'is_bot' => false,
        ]);
        $row = $this->csvRow('admin.traffic.export', $traffic->id);

        $this->assertSame("'=Literal visitor identifier", $row['Visitor ID Token']);
        $this->assertSame('Direct / None', $row['Referrer Origin']);
        $this->assertSame('https://workspace.example.test/contact', $row['Page URL']);
        $this->assertSame('/contact', $row['Path']);
        $this->assertSame('192.0.2.xxx', $row['Masked IP address']);
        $this->assertSame('204', $row['HTTP Status Code']);
    }

    private function inquiry(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Strategy fixture', 'company_name' => 'Fixture company', 'email' => 'strategy@example.test',
            'phone' => '15550101010', 'goal' => 'General campaign', 'budget' => 'Fixed budget',
            'details' => 'A project fixture.',
        ], $overrides);
    }

    private function application(array $overrides = []): array
    {
        return array_replace([
            'name' => 'Creator fixture', 'email' => 'creator@example.test', 'platform' => 'YouTube',
            'handle' => 'fixture', 'niche' => 'Educational content', 'audience_size' => '4000',
        ], $overrides);
    }

    /** @return array<string, string|null> */
    private function csvRow(string $route, int $id): array
    {
        $administrator = User::factory()->create(['role' => User::ROLE_ADMIN, 'status' => 'active']);
        $response = $this->actingAsWithMfa($administrator)->get(route($route))->assertOk();
        $this->assertStringContainsString('text/csv', $response->headers->get('Content-Type', ''));
        $this->assertStringStartsWith('attachment;', $response->headers->get('Content-Disposition', ''));
        $content = $response->baseResponse instanceof StreamedResponse ? $response->streamedContent() : $response->getContent();
        $this->assertIsString($content);

        $csv = fopen('php://memory', 'r+');
        try {
            fwrite($csv, $content);
            rewind($csv);
            $headers = fgetcsv($csv, escape: '');
            $this->assertIsArray($headers);
            while (($cells = fgetcsv($csv, escape: '')) !== false) {
                if (($cells[0] ?? null) === (string) $id) {
                    $this->assertCount(count($headers), $cells);

                    return array_combine($headers, $cells);
                }
            }
        } finally {
            fclose($csv);
        }

        $this->fail('The expected record is missing from the CSV download.');
    }
}
