<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Mobile app push tokens (2026-12-31): the phone's push token (Firebase), saved by the app after
 * sign-in (POST /api/mobile/v1/devices) and removed on sign-out (DELETE /devices/{id}). Nothing is
 * sent yet; this keeps the tokens ready for push notifications. A token belongs to one person: the
 * same phone signing in as somebody else moves it. Safe to run again.
 */
return new class extends Migration {

    public function up(): void
    {
        if (Schema::hasTable('mobile_device_tokens')) {
            return;
        }

        Schema::create('mobile_device_tokens', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('company_id')->nullable();
            $t->unsignedInteger('user_id');
            $t->foreign('user_id')->references('id')->on('users')->cascadeOnDelete();
            $t->char('token_hash', 64)->unique();                 // sha256 of the token, for the lookup
            $t->text('token');
            $t->string('platform', 10);                           // android | ios | web
            $t->string('device_name', 120)->nullable();
            $t->string('app_version', 30)->nullable();
            $t->unsignedBigInteger('personal_access_token_id')->nullable();   // the sign-in it came with
            $t->timestamp('last_seen_at')->nullable();
            $t->timestamps();
            $t->index(['user_id', 'platform']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mobile_device_tokens');
    }
};
