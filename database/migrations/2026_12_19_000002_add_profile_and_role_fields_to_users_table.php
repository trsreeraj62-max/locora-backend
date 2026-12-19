<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('id')->constrained('roles')->nullOnDelete();
            $table->string('phone', 25)->nullable()->after('email');
            $table->string('district', 80)->nullable()->after('phone');
            $table->text('bio')->nullable()->after('district');
            $table->string('avatar_path')->nullable()->after('bio');
            $table->enum('status', ['active', 'suspended'])->default('active')->after('avatar_path');
            $table->timestamp('last_login_at')->nullable()->after('status');

            $table->index(['role_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['role_id']);
            $table->dropIndex(['role_id', 'status']);
            $table->dropColumn([
                'role_id',
                'phone',
                'district',
                'bio',
                'avatar_path',
                'status',
                'last_login_at',
            ]);
        });
    }
};
