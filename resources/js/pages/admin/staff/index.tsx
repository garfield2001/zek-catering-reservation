import { Link } from "@inertiajs/react";
import { TeamTable } from "../../../features/access/components/team-table";
import { Button } from "../../../components/ui/button";
import AdminLayout from "../../../layouts/admin-layout";
import { PaginationControls } from "../../../components/ui/pagination";
import type { Pagination } from "../../../types";
import type { TeamMemberRow } from "../../../features/access/types";
export default function TeamMemberIndex({
    users,
    canCreate,
    filters,
}: {
    users: Pagination<TeamMemberRow>;
    canCreate: boolean;
    filters: { q?: string; status?: string; sort?: string; direction?: string };
}) {
    return (
        <AdminLayout
            title="Team & access"
            description="Manage internal accounts without weakening the Administrator safeguards that protect commercial and operational records."
            section="administration"
        >
            <section
                aria-labelledby="access-model-heading"
                className="mb-5 rounded-2xl border border-slate-200 bg-white p-5"
            >
                <p className="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-700">
                    Access model
                </p>
                <h2
                    id="access-model-heading"
                    className="mt-1 text-lg font-semibold text-slate-950"
                >
                    Give each person only the access they need
                </h2>
                <div className="mt-4 grid gap-3 text-sm sm:grid-cols-3">
                    <p className="rounded-xl bg-emerald-50 p-3 text-emerald-950">
                        <strong className="block">Administrator</strong>
                        Full system access. Important financial and reservation
                        decisions remain Administrator-only.
                    </p>
                    <p className="rounded-xl bg-slate-50 p-3 text-slate-700">
                        <strong className="block">Staff</strong>
                        Access comes only from supported permissions assigned by
                        an Administrator.
                    </p>
                    <p className="rounded-xl bg-slate-50 p-3 text-slate-700">
                        <strong className="block">Inactive account</strong>
                        Cannot sign in. Changes revoke existing sessions so the
                        new access takes effect immediately.
                    </p>
                </div>
            </section>
            {canCreate && (
                <Link
                    href="/admin/staff/create"
                    className="mb-5 inline-block rounded-lg bg-emerald-800 px-4 py-2 text-sm font-semibold text-white"
                >
                    Create account
                </Link>
            )}
            <form
                method="get"
                action="/admin/staff"
                className="mb-5 flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4"
            >
                <label className="min-w-48 flex-1 text-xs font-medium text-slate-600">
                    Search team
                    <input
                        name="q"
                        defaultValue={filters.q}
                        placeholder="Name or email"
                        className="mt-1"
                    />
                </label>
                <label className="text-xs font-medium text-slate-600">
                    Account status
                    <select
                        name="status"
                        defaultValue={filters.status ?? ""}
                        className="mt-1"
                    >
                        <option value="">All statuses</option>
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                    </select>
                </label>
                <label className="text-xs font-medium text-slate-600">
                    Sort by
                    <select
                        name="sort"
                        defaultValue={filters.sort ?? "name"}
                        className="mt-1"
                    >
                        <option value="name">Name</option>
                        <option value="email">Email</option>
                        <option value="created_at">Created</option>
                    </select>
                </label>
                <label className="text-xs font-medium text-slate-600">
                    Order
                    <select
                        name="direction"
                        defaultValue={filters.direction ?? "asc"}
                        className="mt-1"
                    >
                        <option value="asc">Ascending</option>
                        <option value="desc">Descending</option>
                    </select>
                </label>
                <Button variant="secondary">Apply filters</Button>
            </form>
            <TeamTable users={users.data} />
            <PaginationControls {...users} />
        </AdminLayout>
    );
}
