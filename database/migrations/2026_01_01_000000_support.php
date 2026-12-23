<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('tickets', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('customer');
            $t->string('subject');
            $t->text('question');
            $t->string('status')->default('open');
            $t->integer('revision')->default(0);
            $t->text('draft')->default('');
            $t->text('sources')->default('[]');
            $t->timestamps();
            $t->index(['user_id', 'status']);
        });
        Schema::create('articles', function (Blueprint $t) {
            $t->id();
            $t->foreignId('user_id')->constrained();
            $t->string('title');
            $t->text('body');
            $t->unique(['user_id', 'title']);
        });
        Schema::create('decisions', function (Blueprint $t) {
            $t->id();
            $t->foreignId('ticket_id')->unique()->constrained();
            $t->foreignId('user_id')->constrained();
            $t->text('reply');
            $t->timestamp('approved_at');
        });
    }

    public function down(): void
    {
        foreach (['decisions', 'articles', 'tickets'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
