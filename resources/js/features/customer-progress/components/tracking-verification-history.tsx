import { formatManilaTimestamp } from "../../../lib/date-time";

export type TrackingVerification = {
    id: number;
    state: string;
    state_label: string;
    delivery_status: string;
    delivery_label: string;
    failure_label: string | null;
    expires_at: string;
    created_at: string;
    destination_hint: string | null;
    attempts: Array<{
        outcome: "accepted" | "failed";
        provider: string;
        attempted_at: string;
    }>;
};

export function TrackingVerificationHistory({
    verifications,
}: {
    verifications: TrackingVerification[];
}) {
    return (
        <section className="mt-6 rounded-2xl border bg-white p-5">
            <h2 className="font-semibold">SMS tracking verification</h2>
            <p className="mt-1 text-sm text-slate-600">
                Status is privacy-safe. Verification codes are never shown to
                team members.
            </p>
            {verifications.length === 0 ? (
                <p className="mt-4 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">
                    No SMS tracking verification has been requested.
                </p>
            ) : (
                <ol className="mt-4 space-y-3">
                    {verifications.map((verification) => (
                        <li
                            key={verification.id}
                            className="rounded-xl border border-slate-200 p-4 text-sm"
                        >
                            <div className="flex flex-wrap items-center justify-between gap-2">
                                <div>
                                    <p className="font-medium">
                                        {verification.state_label}
                                    </p>
                                    <p className="mt-1 text-slate-600">
                                        {verification.delivery_label}
                                        {verification.destination_hint
                                            ? ` · ${verification.destination_hint}`
                                            : ""}
                                    </p>
                                </div>
                                <span className="rounded-full bg-slate-100 px-2 py-1 text-xs font-semibold text-slate-700">
                                    {verification.delivery_status}
                                </span>
                            </div>
                            <p className="mt-3 text-slate-600">
                                Requested{" "}
                                {formatManilaTimestamp(verification.created_at)}{" "}
                                · expires{" "}
                                {formatManilaTimestamp(verification.expires_at)}
                            </p>
                            {verification.failure_label && (
                                <p className="mt-2 rounded-lg bg-amber-50 p-2 text-amber-950">
                                    {verification.failure_label}
                                </p>
                            )}
                            {verification.attempts.length > 0 && (
                                <p className="mt-2 text-xs text-slate-500">
                                    {verification.attempts.length} transport{" "}
                                    {verification.attempts.length === 1
                                        ? "attempt"
                                        : "attempts"}{" "}
                                    recorded.
                                </p>
                            )}
                        </li>
                    ))}
                </ol>
            )}
        </section>
    );
}
