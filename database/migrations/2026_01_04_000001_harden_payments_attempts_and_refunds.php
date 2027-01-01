<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * TABAN v2 — Track 1: Payments, Callback, Refunds & Reconciliation hardening.
 *
 *   1. payment_attempts  — one row per gateway request attempt, with a unique
 *      authority and optional unique idempotency_key (C-01 / C-02 / M-01 / J-04).
 *   2. payments.authority — promoted from a plain index to a UNIQUE index
 *      (nullable-safe: MySQL & SQLite both allow multiple NULL values in a
 *      unique index, so pending/in-person payments without an authority are fine).
 *   3. refunds.request_token — nullable UNIQUE column for refund idempotency
 *      (M-04 / H-02).
 *
 * All changes are additive and safe on existing seeded data; down() restores
 * the original payments.authority non-unique index and drops the new table/column.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payment_attempts')) {
            Schema::create('payment_attempts', function (Blueprint $table): void {
                $table->id();
                $table->foreignId('payment_id')->constrained('payments')->cascadeOnDelete();
                $table->string('idempotency_key', 120)->nullable()->unique();
                $table->string('gateway', 50)->nullable();
                $table->string('authority', 100)->nullable()->unique();
                $table->unsignedBigInteger('amount')->default(0);
                $table->string('status', 20)->default('initiating');
                $table->timestamp('expires_at')->nullable();
                $table->json('gateway_response')->nullable();
                $table->timestamps();

                $table->index(['payment_id', 'status'], 'payment_attempts_payment_status_idx');
                $table->index(['status', 'updated_at'], 'payment_attempts_status_updated_idx');
            });
        }

        // payments.authority: replace any non-unique index with a unique index.
        $this->ensureUniqueIndex('payments', 'authority', 'payments_authority_unique');

        if (! Schema::hasColumn('refunds', 'request_token')) {
            Schema::table('refunds', function (Blueprint $table): void {
                $table->string('request_token', 64)->nullable()->after('reason');
            });
        }

        $this->ensureUniqueIndex('refunds', 'request_token', 'refunds_request_token_unique');
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_attempts');

        $this->dropIndexIfExists('refunds', 'refunds_request_token_unique');

        if (Schema::hasColumn('refunds', 'request_token')) {
            Schema::table('refunds', function (Blueprint $table): void {
                $table->dropColumn('request_token');
            });
        }

        $this->dropIndexIfExists('payments', 'payments_authority_unique');

        // Restore the original non-unique lookup index on payments.authority.
        if ($this->findIndex('payments', ['authority'], false) === null) {
            Schema::table('payments', function (Blueprint $table): void {
                $table->index('authority', 'payments_authority_index');
            });
        }
    }

    /**
     * Make sure a single-column UNIQUE index exists, dropping a non-unique
     * index on the same column first. Works on SQLite and MySQL.
     */
    private function ensureUniqueIndex(string $table, string $column, string $indexName): void
    {
        if ($this->findIndex($table, [$column], true) !== null) {
            return;
        }

        $plain = $this->findIndex($table, [$column], false);

        if ($plain !== null) {
            Schema::table($table, function (Blueprint $blueprint) use ($plain): void {
                $blueprint->dropIndex($plain['name']);
            });
        }

        Schema::table($table, function (Blueprint $blueprint) use ($column, $indexName): void {
            $blueprint->unique($column, $indexName);
        });
    }

    private function dropIndexIfExists(string $table, string $indexName): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        foreach (Schema::getIndexes($table) as $index) {
            if (($index['name'] ?? null) === $indexName) {
                Schema::table($table, function (Blueprint $blueprint) use ($indexName): void {
                    $blueprint->dropIndex($indexName);
                });

                return;
            }
        }
    }

    /**
     * @param  array<int, string>  $columns
     * @return array{name?: string, columns?: array<int, string>, unique?: bool}|null
     */
    private function findIndex(string $table, array $columns, bool $unique): ?array
    {
        if (! Schema::hasTable($table)) {
            return null;
        }

        $wanted = array_map('strtolower', $columns);

        foreach (Schema::getIndexes($table) as $index) {
            $indexColumns = array_map('strtolower', (array) ($index['columns'] ?? []));

            if ($indexColumns !== $wanted) {
                continue;
            }

            if ((bool) ($index['unique'] ?? false) !== $unique) {
                continue;
            }

            if (($index['primary'] ?? false) === true) {
                continue;
            }

            return $index;
        }

        return null;
    }
};
