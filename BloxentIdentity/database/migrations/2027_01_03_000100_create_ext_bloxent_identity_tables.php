<?php

use App\Models\NotificationTemplate;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const array LETTERS = [
        'bxidentity_wanted' => ['Please show us who you are', "we need something from you: {{ \$check }}.\n\nIt takes a few minutes, also with your phone. Pictures of papers are kept locked, and deleted as soon as we have looked at them.", 'Show it', 'Tell me when something is needed from me'],
        'bxidentity_accepted' => ['Everything is fine', "thank you, {{ \$check }} is done. The pictures you sent are deleted.", 'Open', 'Tell me when my papers were accepted'],
        'bxidentity_again' => ['Please send it once more', "we could not accept what you sent for {{ \$check }}:\n\n{{ \$text }}\n\nThe pictures are deleted. Please send new ones.", 'Send it again', 'Tell me when I have to send something again'],
        'bxidentity_refused' => ['We cannot accept this', "we looked at what you sent for {{ \$check }}, and cannot accept it.\n\n{{ \$text }}\n\nThe pictures are deleted. If this is a mistake, write to us.", 'Open', 'Tell me when my papers were not accepted'],
        'bxidentity_ends' => ['Please show it again soon', "{{ \$check }} is good until {{ \$day }}. Please show it again before, so that nothing stands still.", 'Show it', 'Tell me before my papers are too old'],
    ];

    public function up(): void
    {
        // The words first: a shop with other columns stops here, before a table is made.
        foreach (self::LETTERS as $key => [$title, $text, $press, $prefer]) {
            NotificationTemplate::firstOrNew(['key' => $key])->forceFill([
                'subject' => $title, 'body' => "# $title\n\nHello {{ \$name }},\n\n$text\n\n<div class=\"action\">\n<a class=\"button button-blue\" href=\"{{ \$link }}\">\n$press\n</a>\n</div>",
                'enabled' => true, 'mail_enabled' => 'force', 'in_app_enabled' => 'force', 'in_app_title' => $title, 'in_app_body' => '{{ $check }}', 'in_app_url' => '{{ $link }}', 'edit_preference_message' => $prefer,
            ])->save();
        }
        Schema::create('ext_bxidentity_checks', function (Blueprint $table): void {
            $table->id();
            $table->string('name', 80);
            $table->text('text')->nullable();
            $table->string('way', 10)->default('own');
            $table->json('asks');
            $table->unsignedTinyInteger('age')->nullable();
            $table->string('moment', 10)->default('order');
            $table->string('who', 10)->default('all');
            $table->json('products')->nullable();
            $table->json('countries')->nullable();
            $table->decimal('sum', 12, 2)->nullable();
            $table->boolean('fresh')->default(false);
            $table->unsignedSmallInteger('days')->nullable();
            $table->boolean('on')->default(true);
            $table->timestamps();
        });
        Schema::create('ext_bxidentity_proofs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('check_id')->constrained('ext_bxidentity_checks')->cascadeOnDelete();
            $table->string('state', 10)->default('open')->index();
            $table->longText('answers')->nullable();
            $table->text('kept')->nullable();
            $table->text('text')->nullable();
            $table->string('outside')->nullable();
            $table->json('log')->nullable();
            $table->dateTime('sent_at')->nullable();
            $table->dateTime('until')->nullable();
            $table->dateTime('told_at')->nullable();
            $table->unsignedTinyInteger('told')->default(0);
            $table->timestamps();
            $table->unique(['user_id', 'check_id']);
        });
        Schema::create('ext_bxidentity_files', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proof_id')->constrained('ext_bxidentity_proofs')->cascadeOnDelete();
            $table->unsignedTinyInteger('ask');
            $table->string('path', 60)->unique();
            $table->string('mime', 40);
            $table->unsignedInteger('size');
            $table->timestamps();
        });
        Schema::create('ext_bxidentity_looks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('proof_id')->constrained('ext_bxidentity_proofs')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->dateTime('at');
        });
        Schema::create('ext_bxidentity_waits', function (Blueprint $table): void {
            $table->foreignId('service_id')->primary()->constrained()->cascadeOnDelete();
            $table->boolean('tell')->default(true);
            $table->boolean('passed')->default(false);
            $table->dateTime('at');
        });
        Schema::create('ext_bxidentity_doors', function (Blueprint $table): void {
            $table->id();
            $table->string('slug', 40)->unique();
            $table->string('name', 60);
            $table->string('issuer');
            $table->string('client');
            $table->text('secret')->nullable();
            $table->string('scopes')->default('openid email profile');
            $table->json('domains')->nullable();
            $table->boolean('trust')->default(false);
            $table->boolean('makes')->default(true);
            $table->boolean('only')->default(false);
            $table->boolean('second')->default(false);
            $table->string('claim', 80)->nullable();
            $table->json('roles')->nullable();
            $table->boolean('on')->default(true);
            $table->timestamps();
        });
        Schema::create('ext_bxidentity_links', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('door_id')->constrained('ext_bxidentity_doors')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('sub', 190);
            $table->string('email')->nullable();
            $table->unsignedBigInteger('role')->nullable();
            $table->dateTime('last_at')->nullable();
            $table->timestamps();
            $table->unique(['door_id', 'sub']);
            $table->unique(['door_id', 'user_id']);
        });
    }

    public function down(): void
    {
        foreach (['links', 'doors', 'waits', 'looks', 'files', 'proofs', 'checks'] as $table) {
            Schema::dropIfExists("ext_bxidentity_$table");
        }
        NotificationTemplate::whereIn('key', array_keys(self::LETTERS))->delete();
    }
};
