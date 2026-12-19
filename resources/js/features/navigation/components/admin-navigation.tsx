import { Link } from "@inertiajs/react";
import {
    CalendarCheck2,
    CalendarClock,
    ChevronDown,
    ChefHat,
    ClipboardList,
    CreditCard,
    History,
    LayoutDashboard,
    type LucideIcon,
    Settings2,
    Users,
} from "lucide-react";
import { useState } from "react";

type LinkItem = {
    label: string;
    href: string;
    permissions: string[];
    icon?: LucideIcon;
};

type NavigationGroup = LinkItem & {
    activePaths: string[];
    children: LinkItem[];
};

const dashboard: LinkItem = {
    label: "Dashboard",
    href: "/admin",
    permissions: ["dashboard.view"],
    icon: LayoutDashboard,
};

const DEFAULT_EXPANDED_GROUPS = ["Catalog & Pricing", "Administration"];

const navigation: NavigationGroup[] = [
    {
        label: "Customer Requests",
        href: "/admin/customer-requests",
        permissions: [
            "reservation_request.view",
            "reservation_request.manage",
            "pencil_booking.view",
            "pencil_booking.manage",
            "quotation.view",
            "quotation.manage",
            "payment.view",
            "payment.record",
            "reservation.view",
            "cancellation.manage",
        ],
        icon: CalendarClock,
        activePaths: [
            "/admin/customer-requests",
            "/admin/reservation-requests",
            "/admin/pencil-bookings",
            "/admin/quotations",
        ],
        children: [
            {
                label: "New inquiries",
                href: "/admin/customer-requests?queue=new_inquiries",
                permissions: [
                    "reservation_request.view",
                    "reservation_request.manage",
                ],
            },
            {
                label: "Needs attention",
                href: "/admin/customer-requests?queue=needs_attention",
                permissions: [
                    "reservation_request.view",
                    "reservation_request.manage",
                ],
            },
            {
                label: "Tentative leads",
                href: "/admin/customer-requests?queue=tentative_leads",
                permissions: ["pencil_booking.view", "pencil_booking.manage"],
            },
            {
                label: "Quotation cases",
                href: "/admin/quotations",
                permissions: ["quotation.view", "quotation.manage"],
            },
        ],
    },
    {
        label: "Event Calendar",
        href: "/admin/reservations",
        permissions: ["reservation.view"],
        icon: CalendarCheck2,
        activePaths: ["/admin/reservations"],
        children: [
            {
                label: "Confirmed events",
                href: "/admin/reservations?view=confirmed",
                permissions: ["reservation.view"],
            },
            {
                label: "Capacity management",
                href: "/admin/reservations/capacity",
                permissions: ["reservation.view"],
            },
        ],
    },
    {
        label: "Finance",
        href: "/admin/payments",
        permissions: ["payment.view", "payment.record", "cancellation.manage"],
        icon: CreditCard,
        activePaths: ["/admin/payments", "/admin/cancellations"],
        children: [
            {
                label: "Payments",
                href: "/admin/payments",
                permissions: ["payment.view", "payment.record"],
            },
            {
                label: "Cancellations & refunds",
                href: "/admin/cancellations",
                permissions: ["cancellation.manage"],
            },
        ],
    },
    {
        label: "Catalog & Pricing",
        href: "/admin/food-catalog",
        permissions: [
            "catalog.view",
            "catalog.manage",
            "package.view",
            "package.manage",
            "family.view",
            "family.manage",
        ],
        icon: ChefHat,
        activePaths: [
            "/admin/food-catalog",
            "/admin/catalog",
            "/admin/catering-packages",
            "/admin/add-on-services",
            "/admin/items",
            "/admin/packages",
        ],
        children: [
            {
                label: "Food Catalog",
                href: "/admin/food-catalog",
                permissions: ["catalog.view", "catalog.manage"],
            },
            {
                label: "Catering Packages",
                href: "/admin/catering-packages",
                permissions: ["package.view", "package.manage"],
            },
            {
                label: "Add-on Services",
                href: "/admin/add-on-services",
                permissions: ["family.view", "family.manage"],
            },
        ],
    },
    {
        label: "Administration",
        href: "/admin/business-policies",
        permissions: [
            "quotation.view",
            "quotation.manage",
            "staff.view",
            "audit.view",
        ],
        icon: Settings2,
        activePaths: [
            "/admin/business-policies",
            "/admin/staff",
            "/admin/audit",
        ],
        children: [
            {
                label: "Business Policies",
                href: "/admin/business-policies",
                permissions: ["quotation.view", "quotation.manage"],
            },
            {
                label: "Team & Access",
                href: "/admin/staff",
                permissions: ["staff.view"],
                icon: Users,
            },
            {
                label: "Activity History",
                href: "/admin/audit",
                permissions: ["audit.view"],
                icon: History,
            },
        ],
    },
];

function isVisible(item: LinkItem, permissions: string[]): boolean {
    return item.permissions.some((permission) =>
        permissions.includes(permission),
    );
}

function isGroupActive(group: NavigationGroup, path: string): boolean {
    return group.activePaths.some((prefix) => path.startsWith(prefix));
}

export function parentNavigation(
    path: string,
): Pick<NavigationGroup, "label" | "href"> | null {
    const group = navigation.find((candidate) =>
        isGroupActive(candidate, path),
    );

    return group ? { label: group.label, href: group.href } : null;
}

export function AdminNavigation({
    path,
    location = path,
    permissions,
    onNavigate,
}: {
    path: string;
    location?: string;
    permissions: string[];
    onNavigate?: () => void;
}) {
    const initiallyOpen = navigation
        .filter((group) => isGroupActive(group, path))
        .map((group) => group.label);
    const [openGroups, setOpenGroups] = useState<string[]>([
        ...new Set([...DEFAULT_EXPANDED_GROUPS, ...initiallyOpen]),
    ]);
    const visibleGroups = navigation.filter((group) =>
        isVisible(group, permissions),
    );

    return (
        <div className="space-y-1">
            {isVisible(dashboard, permissions) && (
                <NavigationLink
                    item={dashboard}
                    active={path === "/admin"}
                    onNavigate={onNavigate}
                />
            )}
            {visibleGroups.map((group) => {
                const active = isGroupActive(group, path);
                const expanded = active || openGroups.includes(group.label);
                const children = group.children.filter((item) =>
                    isVisible(item, permissions),
                );
                const Icon = group.icon ?? ClipboardList;

                return (
                    <section
                        key={group.label}
                        className="pt-1"
                        aria-label={group.label}
                    >
                        <div className="flex items-center gap-1">
                            <Link
                                href={group.href}
                                onClick={onNavigate}
                                aria-current={active ? "page" : undefined}
                                className={`flex min-w-0 flex-1 items-center gap-3 rounded-xl px-3 py-3 text-sm font-semibold ${active ? "bg-emerald-50 text-emerald-950 ring-1 ring-inset ring-emerald-100" : "text-slate-700 hover:bg-slate-50"}`}
                            >
                                <Icon size={19} aria-hidden="true" />
                                <span className="truncate">{group.label}</span>
                            </Link>
                            <button
                                type="button"
                                aria-label={`${expanded ? "Collapse" : "Expand"} ${group.label}`}
                                aria-expanded={expanded}
                                onClick={() =>
                                    setOpenGroups((current) =>
                                        current.includes(group.label)
                                            ? current.filter(
                                                  (label) =>
                                                      label !== group.label,
                                              )
                                            : [...current, group.label],
                                    )
                                }
                                className="rounded-lg p-2 text-slate-500 hover:bg-slate-100 hover:text-slate-900"
                            >
                                <ChevronDown
                                    size={17}
                                    className={
                                        expanded
                                            ? "rotate-180 transition-transform"
                                            : "transition-transform"
                                    }
                                    aria-hidden="true"
                                />
                            </button>
                        </div>
                        {expanded && children.length > 0 && (
                            <div className="ml-5 border-l border-slate-200 py-1 pl-3">
                                {children.map((item) => (
                                    <NavigationLink
                                        key={item.href}
                                        item={item}
                                        active={isLinkActive(
                                            item,
                                            path,
                                            location,
                                        )}
                                        onNavigate={onNavigate}
                                        nested
                                    />
                                ))}
                            </div>
                        )}
                    </section>
                );
            })}
        </div>
    );
}

function isLinkActive(item: LinkItem, path: string, location: string): boolean {
    const [itemPath, query] = item.href.split("?");

    return (
        path === itemPath &&
        (query === undefined || location.endsWith(`?${query}`))
    );
}

function NavigationLink({
    item,
    active,
    nested = false,
    onNavigate,
}: {
    item: LinkItem;
    active: boolean;
    nested?: boolean;
    onNavigate?: () => void;
}) {
    return (
        <Link
            href={item.href}
            onClick={onNavigate}
            aria-current={active ? "page" : undefined}
            className={`flex items-center gap-3 rounded-lg px-3 py-2.5 text-sm ${nested ? "font-medium" : "font-semibold"} ${active ? "bg-emerald-50 text-emerald-900" : "text-slate-600 hover:bg-slate-50 hover:text-slate-900"}`}
        >
            {item.label}
        </Link>
    );
}
