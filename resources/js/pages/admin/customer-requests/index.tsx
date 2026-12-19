import { Link } from "@inertiajs/react";
import {
    CustomerCaseQueue,
    type CustomerCaseRecord,
    type CustomerCaseQueueDefinition,
} from "../../../features/customer-requests/components/customer-case-queue";
import AdminLayout from "../../../layouts/admin-layout";

export default function CustomerRequestsIndex({
    queues,
    activeQueue,
    records,
    canCreateRequest,
}: {
    queues: CustomerCaseQueueDefinition[];
    activeQueue: string;
    records: {
        data: CustomerCaseRecord[];
        total: number;
        pagination: {
            current_page: number;
            last_page: number;
            previous_page_url: string | null;
            next_page_url: string | null;
        } | null;
    };
    canCreateRequest: boolean;
}) {
    return (
        <AdminLayout
            title="Customer Requests"
            description="Follow customers from their first inquiry through quotation, payment review, and an Administrator-confirmed event. The labels below describe the next operational step; they do not change business records."
            section="requests"
        >
            <div className="mb-6 flex flex-wrap items-center justify-between gap-3 rounded-2xl border border-emerald-100 bg-emerald-50 p-4">
                <p className="max-w-3xl text-sm leading-6 text-emerald-950">
                    Tentative leads, accepted quotations, and verified payments
                    do not reserve an event date. Capacity is committed only
                    after Administrator confirmation.
                </p>
                {canCreateRequest && (
                    <Link
                        href="/admin/reservation-requests/create"
                        className="shrink-0 rounded-lg bg-emerald-800 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700"
                    >
                        Create internal request
                    </Link>
                )}
            </div>
            <CustomerCaseQueue
                queues={queues}
                activeQueue={activeQueue}
                records={records.data}
                total={records.total}
                pagination={records.pagination}
            />
        </AdminLayout>
    );
}
