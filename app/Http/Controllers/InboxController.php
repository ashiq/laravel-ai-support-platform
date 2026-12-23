<?php

namespace App\Http\Controllers;

use App\Jobs\DraftReply;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class InboxController
{
    private function owned(Request $r, string $table = 'tickets')
    {
        return DB::table($table)->where('user_id', $r->user()->id);
    }

    public function index(Request $r)
    {
        return ['tickets' => $this->owned($r)->orderByDesc('id')->get(), 'articles' => $this->owned($r, 'articles')->orderBy('id')->get(), 'driver' => config('folio.driver')];
    }

    public function create(Request $r)
    {
        $data = $r->validate(['customer' => 'required|string|max:90', 'subject' => 'required|string|max:140', 'question' => 'required|string|max:3000']);

        return ['id' => DB::table('tickets')->insertGetId($data + ['user_id' => $r->user()->id, 'created_at' => now(), 'updated_at' => now()])];
    }

    public function add(Request $r)
    {
        $data = $r->validate(['title' => ['required', 'string', 'max:100', Rule::unique('articles')->where('user_id', $r->user()->id)], 'body' => 'required|string|max:4000']);
        DB::table('articles')->insert($data + ['user_id' => $r->user()->id]);

        return response()->noContent();
    }

    public function change(Request $r, int $id, string $action)
    {
        $input = $r->validate(['revision' => 'required|integer|min:0', 'reply' => 'nullable|string|max:6000']);

        return DB::transaction(function () use ($r, $id, $action, $input) {
            $q = $this->owned($r)->where('id', $id);
            $t = (clone $q)->lockForUpdate()->first();
            abort_unless($t, 404);
            abort_if($t->status === 'approved' || $t->revision != (int) $input['revision'], 409);
            $next = $t->revision + 1;
            if ($action === 'approve') {
                abort_unless($t->status === 'review', 409);
                $reply = $r->validate(['reply' => 'required|string|max:6000'])['reply'];
                DB::table('decisions')->insert(['user_id' => $t->user_id, 'ticket_id' => $id, 'reply' => $reply, 'approved_at' => now()]);
                $values = ['status' => 'approved', 'draft' => $reply];
            } elseif ($action === 'draft') {
                abort_if($t->status === 'drafting' && now()->subMinutes(3)->lt($t->updated_at), 409);
                $values = ['status' => 'drafting', 'draft' => '', 'sources' => '[]'];
                DraftReply::dispatch($id, $next)->afterCommit();
            } else {
                $values = ['status' => 'escalated', 'draft' => ''];
            }
            abort_unless($q->where('revision', $t->revision)->update($values + ['revision' => $next, 'updated_at' => now()]), 409);

            return ['revision' => $next];
        });
    }

    public function events(Request $r, int $id)
    {
        $q = $this->owned($r)->where('id', $id);
        abort_unless($q->exists(), 404);

        return response()->stream(function () use ($q) {
            for ($i = 0; $i < 40 && ! connection_aborted(); $i++) {
                $row = $q->first();
                echo 'data: '.json_encode($row)."\n\n";
                if (ob_get_level()) {
                    ob_flush();
                }flush();
                if (! $row || $row->status !== 'drafting') {
                    break;
                }
                usleep(250000);
            }
        }, 200, ['Content-Type' => 'text/event-stream', 'Cache-Control' => 'no-cache', 'X-Accel-Buffering' => 'no']);
    }
}
