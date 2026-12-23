<?php

namespace Tests\Unit;

use App\Support\Retriever;
use PHPUnit\Framework\TestCase;

class RetrieverTest extends TestCase
{
    public function test_weak_keyword_overlap_is_excluded(): void
    {
        $this->assertSame([], (new Retriever)->search('workspace', [(object) ['title' => 'Guide', 'body' => 'Workspace owner']]));
    }

    public function test_top_two_limit(): void
    {
        $a = (object) ['title' => 'CSV', 'body' => 'Export CSV'];
        $this->assertCount(2, (new Retriever)->search('CSV', [$a, $a, $a]));
    }

    public function test_demo_retrieval_regression(): void
    {
        $d = json_decode(file_get_contents(__DIR__.'/../../database/demo.json'));
        foreach ($d->tickets as $i => $t) {
            $hits = (new Retriever)->search($t->subject.' '.$t->question, $d->articles);
            $this->assertSame(['Annual billing and refunds', 'Workspace invitations', 'Downloading invoices', null, 'Data export'][$i], $hits[0]['title'] ?? null);
        }
    }
}
