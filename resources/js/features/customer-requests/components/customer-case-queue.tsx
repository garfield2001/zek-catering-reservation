import { Link } from "@inertiajs/react";
import { ArrowRight, CalendarDays, Users } from "lucide-react";
import { formatManilaEvent } from "../../../lib/date-time";

export type CustomerCaseQueueDefinition = {
    key: string;
    label: string;
    description: string;
    count: number;
};

export type CustomerCaseRecord = {
    id: string | number;
    kind: string;
    reference: string;
    customer_name: string;
    event_date: string | null;
    event_start_time: string | null;
    guest_count: number | null;
    status: string;
    next_step: string;
    href: string;
};

export function CustomerCaseQueue({
    queues,
    activeQueue,
    records,
    total,
    pagination,
}: {
    queues: CustomerCaseQueueDefinition[];
    activeQueue: string;
    records: CustomerCaseRecord[];
    total: number;
    pagination: {
        current_page: number;
        last_page: number;
        previous_page_url: string | null;
        next_page_url: string | null;
    } | null;
}) {
    const active = queues.find((queue) => queue.key === activeQueue);

    return (
        <div className="space-y-6">
            <nav
                aria-label="Customer request queues"
                className="-mx-1 overflow-x-auto pb-1"
            >
                <div className="flex min-w-max gap-2 px-1">
                    {queues.map((queue) => {
                        const selected = queue.key === activeQueue;

                        return (
                            <Link
                                key={queue.key}
                                href={`/admin/customer-requests?queue=${queue.key}`}
                                aria-current={selected ? "page" : undefined}
                                className={`rounded-xl border px-4 py-3 text-left transition ${selected ? "border-emerald-700 bg-emerald-800 text-white shadow-sm" : "border-slate-200 bg-white text-slate-700 hover:border-emerald-300 hover:bg-emerald-50"}`}
                            >
                                <span className="block text-sm font-semibold">
                                    {queue.label}
                                </span>
                                <span
                                    className={`mt-1 block text-xs ${selected ? "text-emerald-100" : "text-slate-500"}`}
                                >
                                    {queue.count} open
                                </span>
                            </Link>
                        );
                    })}
                </div>
            </nav>

            <section aria-labelledby="queue-heading">
                <div className="flex flex-wrap items-end justify-between gap-3">
                    <div>
                        <p className="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-700">
                            Customer requests
                        </p>
                        <h2
                            id="queue-heading"
                            className="mt-1 text-xl font-semibold text-slate-950"
                        >
                            {active?.label}
                        </h2>
                        <p className="mt-1 max-w-3xl text-sm leading-6 text-slate-600">
                            {active?.description}
                        </p>
                    </div>
                    <p className="text-sm text-slate-500">
                        {pagination === null && records.length < total
                            ? `Latest ${records.length} of ${total}`
                            : `Showing ${records.length} of ${total}`}
                    </p>
                </div>
                {pagination === null && records.length < total && (
                    <p className="mt-2 text-sm text-slate-600">
                        This overview shows the most recent cases first. Open a
                        case or its specialist workspace for its complete record
                        history.
                    </p>
                )}

                {records.length ? (
                    <>
                        <ul className="mt-5 divide-y divide-slate-100 overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
                            {records.map((record) => (
                                <li key={record.id} className="p-4 sm:p-5">
                                    <div className="flex flex-col gap-4 lg:flex-row lg:items-start lg:justify-between">
                                        <div className="min-w-0">
                                            <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                                                <span className="text-xs font-semibold uppercase tracking-wide text-slate-500">
                                                    {record.kind}
                                                </span>
                                                <span className="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-medium text-slate-700">
                                                    {record.status}
                                                </span>
                                            </div>
                                            <Link
                                                href={record.href}
                                                className="mt-2 inline-block text-lg font-semibold text-emerald-900 underline decoration-emerald-300 underline-offset-4 hover:text-emerald-700"
                                            >
                                                {record.customer_name}
                                            </Link>
                                            <p className="mt-1 font-mono text-xs text-slate-500">
                                                {record.reference}
                                            </p>
                                            <p className="mt-3 max-w-2xl text-sm leading-6 text-slate-600">
                                                <strong className="font-medium text-slate-800">
                                                    Next step:
                                                </strong>{" "}
                                                {record.next_step}
                                            </p>
                                        </div>
                                        <div className="shrink-0 rounded-xl bg-slate-50 p-3 text-sm text-slate-600 lg:max-w-64">
                                            {record.event_date ? (
                                                <p className="flex gap-2">
                                                    <CalendarDays
                                                        size={17}
                                                        className="mt-0.5 shrink-0 text-emerald-700"
                                                        aria-hidden="true"
                                                    />
                                                    <span>
                                                        {formatManilaEvent(
                                                            record.event_date,
                                                            record.event_start_time,
                                                        )}
                                                    </span>
                                                </p>
                                            ) : (
                                                <p>
                                                    Event schedule unavailable
                                                </p>
                                            )}
                                            {record.guest_count !== null && (
                                                <p className="mt-2 flex gap-2">
                                                    <Users
                                                        size={17}
                                                        className="shrink-0 text-emerald-700"
                                                        aria-hidden="true"
                                                    />
                                                    {record.guest_count} guests
                                                </p>
                                            )}
                                        </div>
                                    </div>
                                    <Link
                                        href={record.href}
                                        className="mt-4 inline-flex items-center gap-1 text-sm font-semibold text-emerald-800 hover:underline"
                                    >
                                        Open case{" "}
                                        <ArrowRight
                                            size={15}
                                            aria-hidden="true"
                                        />
                                    </Link>
                                </li>
                            ))}
                        </ul>
                        {pagination && pagination.last_page > 1 && (
                            <nav
                                aria-label="Customer request queue pages"
                                className="mt-4 flex items-center justify-between gap-3"
                            >
                                <p className="text-sm text-slate-600">
                                    Page {pagination.current_page} of{" "}
                                    {pagination.last_page}
                                </p>
                                <div className="flex gap-2">
                                    {pagination.previous_page_url && (
                                        <Link
                                            href={pagination.previous_page_url}
                                            className="rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50"
                                        >
                                            Previous
                                        </Link>
                                    )}
                                    {pagination.next_page_url && (
                                        <Link
                                            href={pagination.next_page_url}
                                            className="rounded-lg border border-emerald-800 px-3 py-2 text-sm font-semibold text-emerald-900 hover:bg-emerald-50"
                                        >
                                            Next
                                        </Link>
                                    )}
                                </div>
                            </nav>
                        )}
                    </>
                ) : (
                    <div className="mt-5 rounded-2xl border border-dashed border-slate-300 bg-white p-7 text-sm text-slate-600">
                        There are no cases in this queue. Other queues remain
                        available above when your permissions allow them.
                    </div>
                )}
            </section>
        </div>
    );
}
