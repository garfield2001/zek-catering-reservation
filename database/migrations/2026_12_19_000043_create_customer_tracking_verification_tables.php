<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('customer_tracking_verifications', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_request_id')->constrained()->restrictOnDelete();
            $table->string('code_hash', 255);
            // This value is application-encrypted and cleared once a transport
            // accepts the message. It is never present in a queue payload.
            $table->text('code_ciphertext')->nullable();
            $table->string('state', 24);
            $table->unsignedSmallInteger('attempt_count')->default(0);
            $table->timestampTz('expires_at');
            $table->timestampTz('expired_at')->nullable();
            $table->timestampTz('resend_available_at');
            $table->string('delivery_status', 16);
            $table->timestampTz('last_delivery_attempt_at')->nullable();
            $table->timestampTz('delivery_accepted_at')->nullable();
            $table->timestampTz('delivery_failed_at')->nullable();
            $table->string('delivery_failure_code', 64)->nullable();
            $table->timestampTz('consumed_at')->nullable();
            $table->timestampTz('superseded_at')->nullable();
            $table->timestampTz('locked_at')->nullable();
            $table->timestampsTz();
            $table->index(['reservation_request_id', 'id']);
            $table->index(['delivery_status', 'created_at']);
            $table->index('expires_at');
        });

        Schema::create('customer_tracking_verification_delivery_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_tracking_verification_id')
                ->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('attempt_number');
            $table->string('provider', 80);
            $table->string('outcome', 16);
            $table->string('provider_message_id', 254)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->timestampTz('attempted_at')->useCurrent();
            $table->unique(['customer_tracking_verification_id', 'attempt_number'], 'tracking_verification_delivery_attempt_unique');
            $table->index(['customer_tracking_verification_id', 'id'], 'tracking_verification_delivery_attempt_history_index');
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE customer_tracking_verifications
                ADD CONSTRAINT customer_tracking_verification_integrity CHECK (
                    state IN ('pending_delivery', 'active', 'expired', 'consumed', 'superseded', 'locked', 'delivery_failed')
                    AND delivery_status IN ('queued', 'attempting', 'accepted', 'failed')
                    AND attempt_count BETWEEN 0 AND 5
                    AND expires_at > created_at
                    AND resend_available_at >= created_at
                    AND (
                        (state = 'pending_delivery' AND delivery_status IN ('queued', 'attempting') AND consumed_at IS NULL)
                        OR (state = 'active' AND delivery_status = 'accepted' AND consumed_at IS NULL)
                        OR (state = 'expired' AND expired_at IS NOT NULL AND consumed_at IS NULL)
                        OR (state = 'consumed' AND delivery_status = 'accepted' AND consumed_at IS NOT NULL)
                        OR (state = 'superseded' AND superseded_at IS NOT NULL)
                        OR (state = 'locked' AND delivery_status = 'accepted' AND locked_at IS NOT NULL)
                        OR (state = 'delivery_failed' AND delivery_status = 'failed' AND delivery_failed_at IS NOT NULL)
                    )
                );
            ALTER TABLE customer_tracking_verification_delivery_attempts
                ADD CONSTRAINT customer_tracking_verification_delivery_attempt_integrity CHECK (
                    outcome IN ('accepted', 'failed')
                    AND ((outcome = 'accepted' AND failure_code IS NULL) OR (outcome = 'failed' AND failure_code IS NOT NULL))
                );
            CREATE UNIQUE INDEX customer_tracking_verifications_one_current_per_request
                ON customer_tracking_verifications (reservation_request_id)
                WHERE state IN ('pending_delivery', 'active');
            CREATE OR REPLACE FUNCTION guard_customer_tracking_verification_delivery_attempt_history() RETURNS trigger AS $$
            BEGIN
                IF TG_OP <> 'INSERT' THEN
                    RAISE EXCEPTION 'Customer tracking verification delivery attempts are append-only' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER customer_tracking_verification_delivery_attempts_immutable
                BEFORE UPDATE OR DELETE ON customer_tracking_verification_delivery_attempts
                FOR EACH ROW EXECUTE FUNCTION guard_customer_tracking_verification_delivery_attempt_history();
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Customer tracking verification history is intentionally forward-only.');
    }
};
