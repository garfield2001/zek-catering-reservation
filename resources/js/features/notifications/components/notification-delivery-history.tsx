import { formatManilaTimestamp } from "../../../lib/date-time";

export type NotificationDelivery = {
    id: number;
    event: string;
    recipient: string;
    channel: "email" | "sms";
    status: "queued" | "attempting" | "accepted" | "failed" | "suppressed";
    status_label: string;
    transport_label: string | null;
    failure_label: string | null;
    queued_at: string | null;
    last_attempted_at: string | null;
    accepted_at: string | null;
    failed_at: string | null;
    attempts: Array<{
        id: number;
        outcome: "accepted" | "failed";
        provider: string;
        attempted_at: string;
    }>;
};

function latestTimestamp(delivery: NotificationDelivery): string | null {
    return (
        delivery.accepted_at ??
        delivery.failed_at ??
        delivery.last_attempted_at ??
        delivery.queued_at
    );
}

function statusTone(status: NotificationDelivery["status"]): string {
    if (status === "accepted") {
        return "bg-emerald-100 text-emerald-900";
    }
    if (status === "failed") {
        return "bg-rose-100 text-rose-900";
    }
    if (status === "suppressed") {
        return "bg-slate-200 text-slate-700";
    }

    return "bg-amber-100 text-amber-900";
}

export function NotificationDeliveryHistory({
    deliveries,
}: {
    deliveries: NotificationDelivery[];
}) {
    return (
        <section className="mt-6 rounded-2xl border bg-white p-5">
            <h2 className="font-semibold">Customer communication</h2>
            <p className="mt-1 text-sm text-slate-600">
                Delivery status reflects the configured transport. “Accepted”
                does not prove that a recipient read a message.
            </p>
            {deliveries.length === 0 ? (
                <p className="mt-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">
                    No transactional communications have been planned for this
                    record.
                </p>
            ) : (
                <ol className="mt-4 space-y-3">
                    {deliveries.map((delivery) => {
                        const timestamp = latestTimestamp(delivery);

                        return (
                            <li
                                key={delivery.id}
                                className="rounded-xl border border-slate-200 p-4 text-sm"
                            >
                                <div className="flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <p className="font-medium">
                                            {delivery.event}
                                        </p>
                                        <p className="mt-1 text-slate-600">
                                            {delivery.recipient} ·{" "}
                                            {delivery.channel.toUpperCase()}
                                        </p>
                                    </div>
                                    <span
                                        className={
                                            "rounded-full px-2 py-1 text-xs font-semibold " +
                                            statusTone(delivery.status)
                                        }
                                    >
                                        {delivery.status_label}
                                    </span>
                                </div>
                                {timestamp && (
                                    <p className="mt-3 text-slate-600">
                                        {formatManilaTimestamp(timestamp)}
                                    </p>
                                )}
                                {delivery.transport_label && (
                                    <p className="mt-2 rounded-lg bg-sky-50 p-2 text-sky-950">
                                        {delivery.transport_label}
                                    </p>
                                )}
                                {delivery.failure_label && (
                                    <p className="mt-2 rounded-lg bg-amber-50 p-2 text-amber-950">
                                        {delivery.failure_label}
                                    </p>
                                )}
                                {delivery.attempts.length > 0 && (
                                    <p className="mt-2 text-xs text-slate-500">
                                        {delivery.attempts.length} transport{" "}
                                        {delivery.attempts.length === 1
                                            ? "attempt"
                                            : "attempts"}{" "}
                                        recorded.
                                    </p>
                                )}
                            </li>
                        );
                    })}
                </ol>
            )}
        </section>
    );
}
