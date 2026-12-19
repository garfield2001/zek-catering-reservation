import { Head, Link } from "@inertiajs/react";
import { PaymentHistoryTable } from "../../../features/payments/components/payment-history-table";
import { PaymentRecordForm } from "../../../features/payments/components/payment-record-form";
import type {
    AcceptedQuotationVersion,
    PaymentListItem,
    PaymentMethod,
} from "../../../features/payments/payment-types";
import AdminLayout from "../../../layouts/admin-layout";

export default function PaymentsIndex({
    payments,
    methods,
    quotations,
    acceptedVersions,
    canRecord,
    canVerify,
    canRecordEarlyException,
    canViewQuotations,
    pendingVerificationCount,
}: {
    payments: { data: PaymentListItem[]; links: unknown };
    methods: PaymentMethod[];
    quotations: Array<{ id: number; reference: string }>;
    acceptedVersions: AcceptedQuotationVersion[];
    canRecord: boolean;
    canVerify: boolean;
    canRecordEarlyException: boolean;
    canViewQuotations: boolean;
    pendingVerificationCount: number;
}) {
    const pendingPayments = payments.data.filter(
        (payment) => payment.status === "pending_verification",
    );
    const reviewedPayments = payments.data.filter(
        (payment) => payment.status !== "pending_verification",
    );

    return (
        <AdminLayout
            title="Payments"
            description="Review evidence and recorded receipts first. Verification updates financial history but never confirms an event by itself."
            section="finance"
        >
            <Head title="Payments" />
            <div className="mb-5 flex flex-wrap items-center justify-between gap-3">
                <p className="text-sm text-stone-600">
                    Review submitted proof, record offline receipts, and keep
                    financial history traceable.
                </p>
                <Link
                    className="rounded-lg border px-3 py-2 text-sm font-semibold"
                    href="/admin/business-policies"
                >
                    Customer payment instructions
                </Link>
            </div>
            <section aria-labelledby="payment-review-heading" className="mt-6">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-[0.16em] text-amber-700">
                            Current work
                        </p>
                        <h2
                            id="payment-review-heading"
                            className="mt-1 text-xl font-semibold text-slate-950"
                        >
                            Payments needing verification
                        </h2>
                        <p className="mt-1 text-sm text-slate-600">
                            {pendingVerificationCount === 0
                                ? "There are no payments awaiting Administrator verification."
                                : `${pendingVerificationCount} payment${pendingVerificationCount === 1 ? "" : "s"} await${pendingVerificationCount === 1 ? "s" : ""} review across the current financial records.`}
                        </p>
                    </div>
                </div>
                <div className="mt-4">
                    <PaymentHistoryTable
                        payments={pendingPayments}
                        acceptedVersions={acceptedVersions}
                        canVerify={canVerify}
                        canViewQuotations={canViewQuotations}
                        emptyMessage="No payment submissions or recorded receipts need verification."
                    />
                </div>
            </section>

            {canRecord && (
                <details className="mt-6 rounded-2xl border border-slate-200 bg-white p-5">
                    <summary className="cursor-pointer font-semibold text-slate-950">
                        Record an offline payment
                    </summary>
                    <p className="mt-2 text-sm text-slate-600">
                        Use this only after receiving payment outside the
                        application. An Administrator still verifies the record
                        unless it is an authorized direct entry.
                    </p>
                    <div className="mt-4">
                        <PaymentRecordForm
                            methods={methods}
                            quotations={quotations}
                            canRecordEarlyException={canRecordEarlyException}
                        />
                    </div>
                </details>
            )}

            <section aria-labelledby="payment-history-heading" className="mt-6">
                <h2
                    id="payment-history-heading"
                    className="text-xl font-semibold text-slate-950"
                >
                    Payment history
                </h2>
                <p className="mt-1 text-sm text-slate-600">
                    Verified, rejected, reversed, and reallocated records remain
                    available for financial review.
                </p>
                <div className="mt-4">
                    <PaymentHistoryTable
                        payments={reviewedPayments}
                        acceptedVersions={acceptedVersions}
                        canVerify={canVerify}
                        canViewQuotations={canViewQuotations}
                        emptyMessage="No reviewed payment records appear on this page."
                    />
                </div>
            </section>
        </AdminLayout>
    );
}
