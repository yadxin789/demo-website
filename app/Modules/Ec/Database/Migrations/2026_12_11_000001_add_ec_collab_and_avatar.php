<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    protected $connection = 'ec';

    public function up(): void
    {
        if (Schema::connection('ec')->hasTable('users')
            && ! Schema::connection('ec')->hasColumn('users', 'avatar_path')) {
            Schema::connection('ec')->table('users', function (Blueprint $table) {
                $table->string('avatar_path')->nullable()->after('email');
            });
        }

        if (! Schema::connection('ec')->hasTable('ec_chat_messages')) {
            Schema::connection('ec')->create('ec_chat_messages', function (Blueprint $table) {
                $table->id();
                $table->string('room_code', 64)->index();
                $table->foreignId('user_id')->nullable()->constrained('users');
                $table->text('body');
                $table->timestamp('created_at')->useCurrent();
            });
        }
    }

    public function down(): void
    {
        Schema::connection('ec')->dropIfExists('ec_chat_messages');

        if (Schema::connection('ec')->hasColumn('users', 'avatar_path')) {
            Schema::connection('ec')->table('users', function (Blueprint $table) {
                $table->dropColumn('avatar_path');
            });
        }
    }
};
