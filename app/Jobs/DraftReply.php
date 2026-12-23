<?php

namespace App\Jobs;

use App\Support\Retriever;
use App\Support\Writer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Throwable;

class DraftReply implements ShouldQueue
{
    use Queueable;

    public int $tries = 2;

    public int $timeout = 60;

    public int $backoff = 3;

    public function __construct(public int $ticket, public int $revision) {}

    private function target()
    {
        return DB::table('tickets')->where(['id' => $this->ticket, 'revision' => $this->revision, 'status' => 'drafting']);
    }

    public function handle(Retriever $retriever, Writer $writer): void
    {
        $t = $this->target()->first();
        if (! $t) {
            return;
        }
        $q = $t->subject."\n".$t->question;
        $sources = $retriever->search($q, DB::table('articles')->where('user_id', $t->user_id)->orderBy('id')->cursor());
        if (! $sources) {
            $this->target()->update(['status' => 'escalated']);

            return;
        }
        $this->target()->update(['sources' => json_encode($sources, JSON_THROW_ON_ERROR), 'draft' => '']);
        $text = '';
        $last = 0;
        foreach ($writer->stream($q, $sources) as $chunk) {
            $text .= $chunk;
            if (mb_strlen($text) > 6000) {
                throw new \RuntimeException('Draft too long');
            }
            if (microtime(true) - $last > 0.12) {
                if (! $this->target()->update(['draft' => $text, 'updated_at' => now()])) {
                    return;
                }
                $last = microtime(true);
            }
        }
        preg_match_all('/\[(\d+)\]/', $text, $citations);
        $valid = $citations[1] && min($citations[1]) >= 1 && max($citations[1]) <= count($sources) && ! str_contains($text, 'ESCALATE');
        $this->target()->update(['status' => $valid ? 'review' : 'escalated', 'draft' => $valid ? trim($text) : '', 'updated_at' => now()]);
    }

    public function failed(?Throwable $error): void
    {
        $this->target()->update(['status' => 'failed', 'draft' => '', 'updated_at' => now()]);
    }
}
