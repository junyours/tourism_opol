<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companions', function (Blueprint $table) {
            $table->uuid('id')->primary();

            // Owner of this saved companion/group — the tourist account (profiles.id)
            $table->uuid('tourist_id');

            // 'person' → an individual saved companion (name/sex/origin used)
            // 'group'  → a named group of companions (name = group name, member_ids used)
            $table->enum('type', ['person', 'group'])->default('person');

            // For type='person': the companion's name.
            // For type='group':  the group's own name (e.g. "My Family").
            $table->string('name');

            // Only meaningful when type='person'. Null for groups.
            $table->string('sex')->nullable();
            $table->string('origin')->nullable();

            // Only meaningful when type='group'. Array of companion (type='person')
            // row ids that belong to this group. Null for individual persons.
            $table->json('member_ids')->nullable();

            // Used to sort "recent" companions/groups in the check-in modal —
            // updated whenever this companion/group is used in a check-in.
            $table->timestamp('last_used_at')->nullable();

            $table->timestamps();

            $table->foreign('tourist_id')
                ->references('id')->on('profiles')
                ->onDelete('cascade');

            // Speeds up the main lookup: "give me this tourist's saved companions"
            $table->index(['tourist_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('companions');
    }
};