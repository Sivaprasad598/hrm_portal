<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The client's web address of a quote version: when it was opened, and the answer given there. */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('crm_quote_links')) {
            Schema::create('crm_quote_links', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('company_id');
                $t->unsignedBigInteger('quote_id')->index();
                $t->string('token_hash', 64)->unique();
                $t->text('token');                                   // encrypted: to show and send the same address again
                $t->unsignedInteger('views')->default(0);
                $t->timestamp('first_viewed_at')->nullable();
                $t->timestamp('last_viewed_at')->nullable();
                $t->string('response', 12)->nullable();              // accepted | declined
                $t->string('response_name', 150)->nullable();
                $t->text('response_note')->nullable();
                $t->string('response_ip', 45)->nullable();
                $t->timestamp('responded_at')->nullable();
                $t->timestamp('cancelled_at')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('crm_quote_links');
    }
};
