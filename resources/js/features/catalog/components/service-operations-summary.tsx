import { Package, ShoppingBasket, UtensilsCrossed } from "lucide-react";
import { serviceBehaviors } from "../service-behaviors";
import type { Collection } from "../types";

const customerExperience: Record<Collection["behavior_type"], string> = {
    main_package:
        "Customers configure this as their main catering package during an inquiry.",
    package:
        "Customers choose a published package and complete only the food choices that its package rules allow.",
    packed_meal:
        "Customers choose packed meals in one uniform selection or valid split groups, subject to the package minimum and quantity rules.",
    fixed_bundle:
        "Customers receive the published fixed inclusions. They cannot substitute foods in this bundle.",
    direct_sale:
        "Customers add individually priced Food Items. Each published item keeps its own price and minimum order.",
};

export function ServiceOperationsSummary({
    family,
    packageCount,
    listingCount,
}: {
    family: Collection;
    packageCount: number;
    listingCount: number;
}) {
    const behavior = serviceBehaviors.find(
        (item) => item.value === family.behavior_type,
    );
    const publishedCount =
        family.behavior_type === "direct_sale" ? listingCount : packageCount;
    const noun = family.behavior_type === "direct_sale" ? "items" : "packages";

    return (
        <section
            aria-labelledby="service-summary-heading"
            className="mb-6 grid gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm lg:grid-cols-[1.2fr_.8fr]"
        >
            <div>
                <p className="text-xs font-semibold uppercase tracking-[0.16em] text-emerald-700">
                    Customer experience
                </p>
                <h2
                    id="service-summary-heading"
                    className="mt-1 text-lg font-semibold text-slate-950"
                >
                    {behavior?.label ?? "Add-on service"}
                </h2>
                <p className="mt-2 text-sm leading-6 text-slate-600">
                    {customerExperience[family.behavior_type]}
                </p>
            </div>
            <dl className="grid gap-3 text-sm sm:grid-cols-2 lg:grid-cols-1">
                <div className="rounded-xl bg-slate-50 p-3">
                    <dt className="flex items-center gap-2 text-slate-500">
                        <Package size={16} aria-hidden="true" />
                        Available configuration
                    </dt>
                    <dd className="mt-1 font-semibold text-slate-950">
                        {publishedCount} configured {noun}
                    </dd>
                </div>
                <div className="rounded-xl bg-slate-50 p-3">
                    <dt className="flex items-center gap-2 text-slate-500">
                        <UtensilsCrossed size={16} aria-hidden="true" />
                        Customer availability
                    </dt>
                    <dd className="mt-1 font-semibold text-slate-950">
                        {family.archived_at
                            ? "Archived — unavailable for new inquiries"
                            : family.active
                              ? "Enabled — published records remain required"
                              : "Disabled — unavailable for new inquiries"}
                    </dd>
                </div>
                {family.behavior_type === "direct_sale" && (
                    <div className="rounded-xl bg-slate-50 p-3 sm:col-span-2 lg:col-span-1">
                        <dt className="flex items-center gap-2 text-slate-500">
                            <ShoppingBasket size={16} aria-hidden="true" />
                            Pricing model
                        </dt>
                        <dd className="mt-1 font-semibold text-slate-950">
                            Each Food Item has its own published selling price.
                        </dd>
                    </div>
                )}
            </dl>
        </section>
    );
}
