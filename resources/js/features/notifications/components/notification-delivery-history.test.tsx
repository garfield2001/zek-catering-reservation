import { cleanup, render, screen } from "@testing-library/react";
import { afterEach, describe, expect, it } from "vitest";
import {
    NotificationDeliveryHistory,
    type NotificationDelivery,
} from "./notification-delivery-history";

afterEach(cleanup);

const deliveries: NotificationDelivery[] = [
    {
        id: 1,
        event: "Quotation issued",
        recipient: "Customer",
        channel: "email",
        status: "accepted",
        status_label: "Accepted by configured transport",
        transport_label:
            "Recorded by a local log transport; no real message was sent.",
        failure_label: null,
        queued_at: "2026-12-18T02:00:00+00:00",
        last_attempted_at: "2026-12-18T02:01:00+00:00",
        accepted_at: "2026-12-18T02:01:01+00:00",
        failed_at: null,
        attempts: [
            {
                id: 1,
                outcome: "accepted",
                provider: "log",
                attempted_at: "2026-12-18T02:01:01+00:00",
            },
        ],
    },
    {
        id: 2,
        event: "Payment evidence received",
        recipient: "Customer",
        channel: "sms",
        status: "suppressed",
        status_label: "Not sent",
        transport_label: null,
        failure_label:
            "SMS notifications are disabled until a provider is configured.",
        queued_at: null,
        last_attempted_at: null,
        accepted_at: null,
        failed_at: null,
        attempts: [],
    },
];

describe("NotificationDeliveryHistory", () => {
    it("uses transport-acceptance wording and explains a suppressed channel", () => {
        render(<NotificationDeliveryHistory deliveries={deliveries} />);

        expect(screen.getByText("Customer communication")).toBeVisible();
        expect(
            screen.getByText("Accepted by configured transport"),
        ).toBeVisible();
        expect(
            screen.getByText(/does not prove that a recipient read a message/i),
        ).toBeVisible();
        expect(
            screen.getByText(
                "Recorded by a local log transport; no real message was sent.",
            ),
        ).toBeVisible();
        expect(
            screen.getByText(
                "SMS notifications are disabled until a provider is configured.",
            ),
        ).toBeVisible();
        expect(screen.getByText("1 transport attempt recorded.")).toBeVisible();
    });

    it("explains when no transactional communications were planned", () => {
        render(<NotificationDeliveryHistory deliveries={[]} />);

        expect(
            screen.getByText(
                "No transactional communications have been planned for this record.",
            ),
        ).toBeVisible();
    });
});
