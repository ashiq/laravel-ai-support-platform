<?php

namespace Tests\Feature;

use App\Jobs\DraftReply;
use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class InboxTest extends TestCase
{
    use DatabaseMigrations;

    protected function setUp(): void
    {
        parent::setUp();
        config(['folio.driver' => 'extractive']);
        Http::preventStrayRequests();
        $this->seed();
        $this->actingAs(User::first());
    }

    private function ticket($id = 1)
    {
        return DB::table('tickets')->find($id);
    }

    private function runDraft($id = 1)
    {
        DB::table('tickets')->where('id', $id)->update(['status' => 'drafting', 'revision' => 1]);
        DraftReply::dispatchSync($id, 1);

        return $this->ticket($id);
    }

    private function mockModel(string $answer): void
    {
        config(['folio.driver' => 'ollama']);
        Http::fake(['*/api/chat' => Http::response(json_encode(['message' => ['content' => $answer], 'done' => false])."\n".'{"done":true}'."\n")]);
    }

    public function test_guest_requires_authentication(): void
    {
        auth()->logout();
        $this->getJson('/inbox')->assertUnauthorized();
    }

    public function test_another_agent_cannot_access_inbox_data(): void
    {
        $this->actingAs(User::factory()->create());
        $this->getJson('/inbox')->assertJsonCount(0, 'articles')->assertJsonCount(0, 'tickets');
        $this->getJson('/tickets/1/events')->assertNotFound();
        $this->postJson('/tickets/1/draft', ['revision' => 0])->assertNotFound();
    }

    public function test_required_fields(): void
    {
        $this->postJson('/tickets', [])->assertUnprocessable()->assertJsonValidationErrors(['customer', 'subject', 'question']);
    }

    public function test_new_ticket_is_owned(): void
    {
        $this->postJson('/tickets', ['subject' => 'Lost', 'customer' => 'A', 'question' => 'Help', 'user_id' => 900])->assertOk();
        $this->assertDatabaseHas('tickets', ['subject' => 'Lost', 'user_id' => auth()->id()]);
    }

    public function test_article_titles_are_unique_per_agent(): void
    {
        $data = ['title' => 'Data export', 'body' => 'Example'];
        $this->postJson('/articles', $data)->assertUnprocessable();
        $this->actingAs(User::factory()->create());
        $this->postJson('/articles', $data)->assertNoContent();
    }

    public function test_job_enqueued_and_stale_revision_refused(): void
    {
        Queue::fake();
        $this->postJson('/tickets/1/draft', ['revision' => 0])->assertOk();
        Queue::assertPushed(DraftReply::class, 1);
        $this->postJson('/tickets/1/draft', ['revision' => 0])->assertConflict();
        $this->postJson('/tickets/1/draft', ['revision' => 1])->assertConflict();
    }

    public function test_handoff_invalidates_inflight_job(): void
    {
        Queue::fake();
        $this->postJson('/tickets/1/draft', ['revision' => 0])->assertOk();
        $this->postJson('/tickets/1/escalate', ['revision' => 1])->assertOk();
        app()->call([new DraftReply(1, 1), 'handle']);
        $this->assertSame('escalated', $this->ticket()->status);
    }

    public function test_no_match_skips_model(): void
    {
        config(['folio.driver' => 'ollama']);
        $this->assertSame('escalated', $this->runDraft(4)->status);
        Http::assertNothingSent();
    }

    public function test_evidence_excludes_other_users(): void
    {
        DB::table('articles')->insert(['title' => 'Annual renewal refund', 'body' => 'PRIVATE', 'user_id' => User::factory()->create()->id]);
        $t = $this->runDraft();
        $this->assertStringContainsString('14 days', $t->draft);
        $this->assertStringNotContainsString('PRIVATE', $t->sources);
    }

    public function test_streamed_model_draft(): void
    {
        $this->mockModel('Eligible within 14 days [1]');
        $t = $this->runDraft();
        $this->assertSame('review', $t->status);
        $this->assertSame('Eligible within 14 days [1]', $t->draft);
        Http::assertSent(fn ($request) => $request['stream'] && str_contains($request['messages'][1]['content'], '14 days'));
    }

    public function test_bogus_reference_escalates(): void
    {
        $this->mockModel('Free [9]');
        $t = $this->runDraft();
        $this->assertSame('escalated', $t->status);
        $this->assertSame('', $t->draft);
    }

    public function test_uncited_answer_escalates(): void
    {
        $this->mockModel('Unverified');
        $this->assertSame('escalated', $this->runDraft()->status);
    }

    public function test_approval_requires_review(): void
    {
        $this->postJson('/tickets/1/approve', ['reply' => 'Hi', 'revision' => 0])->assertConflict();
    }

    public function test_approval_is_final_and_audited(): void
    {
        $this->runDraft();
        $this->postJson('/tickets/1/approve', ['revision' => 1])->assertUnprocessable();
        $this->postJson('/tickets/1/approve', ['reply' => 'Edited', 'revision' => 1])->assertOk();
        $this->postJson('/tickets/1/escalate', ['revision' => 2])->assertConflict();
        $this->assertDatabaseHas('decisions', ['reply' => 'Edited', 'ticket_id' => 1, 'user_id' => auth()->id()]);
    }

    public function test_terminal_stream_returns_current_snapshot(): void
    {
        $this->runDraft();
        $r = $this->get('/tickets/1/events')->assertOk();
        $this->assertStringContainsString('"status":"review"', $r->streamedContent());
    }

    public function test_failed_job_clears_partial_content(): void
    {
        DB::table('tickets')->where('id', 1)->update(['status' => 'drafting', 'draft' => 'partial']);
        (new DraftReply(1, 0))->failed(null);
        $this->assertSame('failed', $this->ticket()->status);
        $this->assertSame('', $this->ticket()->draft);
    }

    public function test_truncated_model_stream_fails(): void
    {
        config(['folio.driver' => 'ollama']);
        Http::fake(['*/api/chat' => Http::response('{"message":{"content":"Incomplete [1]"}}'."\n")]);
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Incomplete provider stream');
        $this->runDraft();
    }
}
