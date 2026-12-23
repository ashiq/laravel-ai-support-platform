<?php

namespace App\Support;

class Retriever
{
    private function terms(string $text): array
    {
        $tokens = preg_split('/[^\pL\pN]+/u', mb_strtolower($text));

        return array_unique(array_diff(array_filter($tokens, fn ($v) => mb_strlen($v) > 2), explode(' ', 'and the that with can how our you this from have what where will for are get our under was who after within only your')));
    }

    // Rank short passages, giving title matches more weight than body matches.
    public function search(string $query, iterable $articles): array
    {
        $terms = $this->terms($query);
        $hits = [];
        foreach ($articles as $doc) {
            foreach (mb_str_split($doc->body, 700) as $passage) {
                $title = array_intersect($terms, $this->terms($doc->title));
                $body = array_intersect($terms, $this->terms($passage));
                $score = 2 * count($title) + count($body);
                if ($score >= 3) {
                    $hits[] = ['title' => $doc->title, 'excerpt' => $passage, 'score' => $score];
                }
            }
        }
        usort($hits, fn ($a, $b) => $b['score'] <=> $a['score']);

        return array_slice(array_values(array_filter($hits, fn ($x) => $x['score'] >= ($hits[0]['score'] ?? 0) * 0.75)), 0, 2);
    }
}
