<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('reservation_request_id')->nullable()->constrained()->restrictOnDelete();
            $table->foreignId('quotation_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('event_type', 80);
            $table->string('source_type', 80);
            $table->unsignedBigInteger('source_id');
            $table->string('deduplication_key', 160)->unique();
            $table->string('recipient_kind', 24);
            $table->foreignId('recipient_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('channel', 12);
            $table->string('recipient_address', 254)->nullable();
            $table->string('status', 16);
            $table->jsonb('content_snapshot');
            $table->text('action_url')->nullable();
            $table->timestampTz('queued_at')->nullable();
            $table->timestampTz('last_attempted_at')->nullable();
            $table->timestampTz('accepted_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->timestampsTz();
            $table->index(['reservation_request_id', 'id']);
            $table->index(['quotation_id', 'id']);
            $table->index(['status', 'queued_at']);
            $table->index(['source_type', 'source_id']);
        });

        Schema::create('notification_delivery_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('notification_delivery_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('attempt_number');
            $table->string('provider', 80);
            $table->string('outcome', 16);
            $table->string('provider_message_id', 254)->nullable();
            $table->string('failure_code', 64)->nullable();
            $table->timestampTz('attempted_at')->useCurrent();
            $table->unique(['notification_delivery_id', 'attempt_number']);
            $table->index(['notification_delivery_id', 'id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE notification_deliveries ADD CONSTRAINT notification_delivery_integrity CHECK (
                (reservation_request_id IS NOT NULL OR quotation_id IS NOT NULL)
                AND recipient_kind IN ('customer', 'team_member')
                AND (
                    (recipient_kind = 'customer' AND recipient_user_id IS NULL)
                    OR (recipient_kind = 'team_member' AND recipient_user_id IS NOT NULL)
                )
                AND channel IN ('email', 'sms')
                AND status IN ('queued', 'attempting', 'accepted', 'failed', 'suppressed')
                AND jsonb_typeof(content_snapshot) = 'object'
                AND (
                    (status = 'queued' AND queued_at IS NOT NULL AND accepted_at IS NULL AND failed_at IS NULL)
                    OR (status = 'attempting' AND queued_at IS NOT NULL AND last_attempted_at IS NOT NULL AND accepted_at IS NULL AND failed_at IS NULL)
                    OR (status = 'accepted' AND queued_at IS NOT NULL AND accepted_at IS NOT NULL AND failed_at IS NULL)
                    OR (status = 'failed' AND queued_at IS NOT NULL AND failed_at IS NOT NULL AND failure_code IS NOT NULL)
                    OR (status = 'suppressed' AND queued_at IS NULL AND accepted_at IS NULL AND failed_at IS NULL AND failure_code IS NOT NULL)
                )
            );
            ALTER TABLE notification_delivery_attempts ADD CONSTRAINT notification_delivery_attempt_integrity CHECK (
                outcome IN ('accepted', 'failed')
                AND ((outcome = 'accepted' AND failure_code IS NULL) OR (outcome = 'failed' AND failure_code IS NOT NULL))
            );
            CREATE OR REPLACE FUNCTION guard_notification_delivery_attempt_history() RETURNS trigger AS $$
            BEGIN
                IF TG_OP <> 'INSERT' THEN
                    RAISE EXCEPTION 'Notification delivery attempts are append-only' USING ERRCODE = '23514';
                END IF;
                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;
            CREATE TRIGGER notification_delivery_attempts_immutable
                BEFORE UPDATE OR DELETE ON notification_delivery_attempts
                FOR EACH ROW EXECUTE FUNCTION guard_notification_delivery_attempt_history();
            SQL);
    }

    public function down(): void
    {
        throw new RuntimeException('Operational notification history is intentionally forward-only.');
    }
};
