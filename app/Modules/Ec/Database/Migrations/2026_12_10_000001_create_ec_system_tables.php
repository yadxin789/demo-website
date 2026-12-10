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
        Schema::connection('ec')->create('departments', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 120);
            $table->integer('sort')->default(0);
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
        });

        Schema::connection('ec')->create('positions', function (Blueprint $table) {
            $table->id();
            $table->string('code', 64)->unique();
            $table->string('name', 120);
            $table->foreignId('department_id')->nullable()->constrained('departments');
            $table->string('role_code', 64)->unique();
            $table->text('description')->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
        });

        Schema::connection('ec')->create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('username', 120)->unique();
            $table->string('email')->unique();
            $table->foreignId('department_id')->nullable()->constrained('departments');
            $table->foreignId('position_id')->nullable()->constrained('positions');
            $table->string('password');
            $table->string('status', 16)->default('active')->index();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

        Schema::connection('ec')->create('ec_notifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('title');
            $table->text('body')->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::connection('ec')->create('audit_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users');
            $table->string('action', 80)->index();
            $table->string('subject', 160)->nullable();
            $table->text('detail')->nullable();
            $table->string('ip_address', 64)->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    public function down(): void
    {
        foreach (['audit_logs', 'ec_notifications', 'users', 'positions', 'departments'] as $table) {
            Schema::connection('ec')->dropIfExists($table);
        }
    }
};
