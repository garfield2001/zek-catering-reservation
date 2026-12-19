import { useForm } from "@inertiajs/react";
import {
    cloneElement,
    useEffect,
    useId,
    useRef,
    useState,
    type ReactElement,
} from "react";
import StorefrontLayout from "../../../layouts/storefront-layout";
import { formatManilaTimestamp } from "../../../lib/date-time";

type TrackingMethod = "sms" | "access-code";

type PendingSmsVerification = {
    reference: string;
    mobile_number: string;
    masked_mobile: string | null;
    expires_at: string | null;
    resend_available_at: string | null;
    delivery_status: "queued" | "attempting" | "accepted" | "failed";
};

export default function CustomerProgressLookup({
    smsVerificationAvailable,
    pendingSmsVerification,
    smsVerificationNotice,
}: {
    smsVerificationAvailable: boolean;
    pendingSmsVerification: PendingSmsVerification | null;
    smsVerificationNotice: string | null;
}) {
    const [method, setMethod] = useState<TrackingMethod>(
        smsVerificationAvailable ? "sms" : "access-code",
    );
    const smsForm = useForm({
        reference: pendingSmsVerification?.reference ?? "",
        mobile_number: pendingSmsVerification?.mobile_number ?? "",
    });
    const verificationForm = useForm({ verification_code: "" });
    const accessForm = useForm({
        reference: "",
        mobile_number: "",
        access_code: "",
    });
    const accessErrors = accessForm.errors as Record<
        string,
        string | undefined
    >;

    const showAccessCode = () => {
        smsForm.clearErrors();
        verificationForm.clearErrors();
        setMethod("access-code");
    };
    const showSms = () => {
        accessForm.clearErrors();
        setMethod("sms");
    };
    const requestCode = () => {
        verificationForm.reset();
        verificationForm.clearErrors();
        smsForm.post("/track-request/sms-verification");
    };

    return (
        <StorefrontLayout title="Track Your Request">
            <div className="mx-auto max-w-2xl px-4 py-12 sm:px-6 sm:py-16">
                <p className="text-xs font-bold uppercase tracking-[.16em] text-amber-700">
                    Customer progress
                </p>
                <h1 className="mt-3 font-serif text-4xl font-bold text-emerald-950">
                    Track Your Request
                </h1>
                <p className="mt-4 leading-7 text-stone-600">
                    Verify with a code sent to the mobile number registered on
                    your request.
                </p>

                {smsVerificationAvailable && method === "sms" ? (
                    <section
                        aria-labelledby="sms-verification-heading"
                        className="mt-8 rounded-2xl border border-emerald-200 bg-white p-5 sm:p-6"
                    >
                        <h2
                            id="sms-verification-heading"
                            className="text-lg font-semibold text-emerald-950"
                        >
                            Verify by SMS
                        </h2>
                        <p className="mt-1 text-sm leading-6 text-stone-600">
                            We send a six-digit code only to the mobile number
                            already registered with the request. Philippine
                            formats such as 09171234567 or +639171234567 work.
                        </p>
                        {smsVerificationNotice && (
                            <p
                                className="mt-4 rounded-lg bg-amber-50 p-3 text-sm text-amber-950"
                                role="status"
                            >
                                {smsVerificationNotice}
                            </p>
                        )}
                        <form
                            className="mt-5 grid gap-4 sm:grid-cols-2"
                            onSubmit={(event) => {
                                event.preventDefault();
                                requestCode();
                            }}
                        >
                            <Field
                                label="Request reference"
                                error={smsForm.errors.reference}
                            >
                                <input
                                    required
                                    autoComplete="off"
                                    value={smsForm.data.reference}
                                    onChange={(event) =>
                                        smsForm.setData(
                                            "reference",
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1 w-full"
                                />
                            </Field>
                            <Field
                                label="Registered mobile number"
                                error={smsForm.errors.mobile_number}
                            >
                                <input
                                    required
                                    inputMode="tel"
                                    autoComplete="tel"
                                    placeholder="09171234567"
                                    value={smsForm.data.mobile_number}
                                    onChange={(event) =>
                                        smsForm.setData(
                                            "mobile_number",
                                            event.target.value,
                                        )
                                    }
                                    className="mt-1 w-full"
                                />
                            </Field>
                            <div className="sm:col-span-2">
                                <button
                                    type="submit"
                                    disabled={smsForm.processing}
                                    className="rounded-xl bg-emerald-800 px-5 py-3 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-60"
                                >
                                    {smsForm.processing
                                        ? "Preparing code..."
                                        : "Send Verification Code"}
                                </button>
                            </div>
                        </form>

                        {pendingSmsVerification && (
                            <SmsCodeForm
                                form={verificationForm}
                                pending={pendingSmsVerification}
                                onResend={requestCode}
                                resendProcessing={smsForm.processing}
                            />
                        )}

                        <AlternativeMethodButton onClick={showAccessCode} />
                    </section>
                ) : smsVerificationAvailable ? (
                    <AccessCodeForm
                        form={accessForm}
                        errors={accessErrors}
                        onUseSms={showSms}
                    />
                ) : (
                    <>
                        <section
                            className="mt-8 rounded-2xl border border-amber-200 bg-amber-50 p-5 text-sm leading-6 text-amber-950"
                            role="status"
                        >
                            SMS verification is not available right now. Use
                            your Customer Access Code below, or contact ZEK
                            Catering for assistance.
                        </section>
                        <AccessCodeForm
                            form={accessForm}
                            errors={accessErrors}
                        />
                    </>
                )}
            </div>
        </StorefrontLayout>
    );
}

function AlternativeMethodButton({ onClick }: { onClick: () => void }) {
    return (
        <button
            type="button"
            onClick={onClick}
            className="mt-5 text-sm font-semibold text-emerald-800 underline underline-offset-4"
        >
            Use Customer Access Code instead
        </button>
    );
}

function AccessCodeForm({
    form,
    errors,
    onUseSms,
}: {
    form: ReturnType<
        typeof useForm<{
            reference: string;
            mobile_number: string;
            access_code: string;
        }>
    >;
    errors: Record<string, string | undefined>;
    onUseSms?: () => void;
}) {
    return (
        <section
            aria-labelledby="access-code-heading"
            className="mt-8 rounded-2xl border bg-white p-5 sm:p-6"
        >
            <h2
                id="access-code-heading"
                className="text-lg font-semibold text-emerald-950"
            >
                Use Customer Access Code
            </h2>
            <p className="mt-1 text-sm leading-6 text-stone-600">
                Enter the private code shown after your inquiry was submitted.
            </p>
            <form
                onSubmit={(event) => {
                    event.preventDefault();
                    form.post("/track-request/access");
                }}
                className="mt-5 space-y-4"
            >
                {errors.access && (
                    <p
                        role="alert"
                        className="rounded-lg bg-rose-50 p-3 text-sm text-rose-800"
                    >
                        {errors.access}
                    </p>
                )}
                <Field label="Request reference" error={form.errors.reference}>
                    <input
                        required
                        autoComplete="off"
                        value={form.data.reference}
                        onChange={(event) =>
                            form.setData("reference", event.target.value)
                        }
                        className="mt-1 w-full"
                    />
                </Field>
                <Field
                    label="Registered mobile number"
                    error={form.errors.mobile_number}
                >
                    <input
                        required
                        inputMode="tel"
                        autoComplete="tel"
                        value={form.data.mobile_number}
                        onChange={(event) =>
                            form.setData("mobile_number", event.target.value)
                        }
                        className="mt-1 w-full"
                    />
                </Field>
                <Field label="Customer Access Code" error={errors.access_code}>
                    <input
                        required
                        autoComplete="off"
                        value={form.data.access_code}
                        onChange={(event) =>
                            form.setData("access_code", event.target.value)
                        }
                        className="mt-1 w-full font-mono uppercase"
                    />
                </Field>
                <button
                    disabled={form.processing}
                    className="rounded-xl border border-emerald-800 px-5 py-3 text-sm font-semibold text-emerald-900 disabled:cursor-not-allowed disabled:opacity-60"
                >
                    {form.processing ? "Verifying..." : "View my request"}
                </button>
            </form>
            {onUseSms && (
                <button
                    type="button"
                    onClick={onUseSms}
                    className="mt-5 text-sm font-semibold text-emerald-800 underline underline-offset-4"
                >
                    Use SMS verification instead
                </button>
            )}
        </section>
    );
}

function SmsCodeForm({
    form,
    pending,
    onResend,
    resendProcessing,
}: {
    form: ReturnType<typeof useForm<{ verification_code: string }>>;
    pending: PendingSmsVerification;
    onResend: () => void;
    resendProcessing: boolean;
}) {
    const codeInput = useRef<HTMLInputElement>(null);
    const resendAvailable = useResendAvailable(pending.resend_available_at);

    useEffect(() => {
        codeInput.current?.focus();
    }, []);

    return (
        <form
            className="mt-6 border-t border-stone-200 pt-5"
            onSubmit={(event) => {
                event.preventDefault();
                form.post("/track-request/sms-verification/confirm");
            }}
        >
            <h3 className="font-semibold text-emerald-950">Enter your code</h3>
            <p className="mt-1 text-sm leading-6 text-stone-600" role="status">
                {pending.delivery_status === "accepted"
                    ? "A code was sent to"
                    : "We are preparing a code for"}{" "}
                {pending.masked_mobile ?? "your registered mobile number"}.
                {pending.expires_at && (
                    <>
                        {" "}
                        It expires {formatManilaTimestamp(pending.expires_at)}.
                    </>
                )}
            </p>
            {pending.delivery_status !== "accepted" && (
                <p className="mt-2 text-sm leading-6 text-stone-600">
                    If the message does not arrive shortly, refresh this page to
                    check its status or use the Customer Access Code alternative
                    below.
                </p>
            )}
            <div className="mt-4 flex flex-wrap items-end gap-3">
                <Field
                    label="Six-digit verification code"
                    error={form.errors.verification_code}
                >
                    <input
                        ref={codeInput}
                        required
                        maxLength={6}
                        inputMode="numeric"
                        autoComplete="one-time-code"
                        pattern="[0-9]{6}"
                        value={form.data.verification_code}
                        onChange={(event) =>
                            form.setData(
                                "verification_code",
                                event.target.value
                                    .replace(/\D/g, "")
                                    .slice(0, 6),
                            )
                        }
                        className="mt-1 w-52 font-mono tracking-[.3em]"
                    />
                </Field>
                <button
                    type="submit"
                    disabled={form.processing}
                    className="rounded-xl bg-emerald-800 px-5 py-3 text-sm font-semibold text-white disabled:cursor-not-allowed disabled:opacity-60"
                >
                    {form.processing
                        ? "Verifying..."
                        : "Verify & Track Request"}
                </button>
            </div>
            <div className="mt-4 flex flex-wrap items-center gap-3 text-sm">
                <button
                    type="button"
                    disabled={!resendAvailable || resendProcessing}
                    onClick={onResend}
                    className="font-semibold text-emerald-800 underline underline-offset-4 disabled:cursor-not-allowed disabled:text-stone-400"
                >
                    {resendProcessing ? "Preparing code..." : "Send a new code"}
                </button>
                {resendAvailable ? (
                    <span className="text-stone-600">
                        Sending a new code makes the previous one unusable.
                    </span>
                ) : pending.resend_available_at ? (
                    <span className="text-stone-600" role="status">
                        You can send a new code after{" "}
                        {formatManilaTimestamp(pending.resend_available_at)}.
                    </span>
                ) : null}
            </div>
        </form>
    );
}

function useResendAvailable(availableAt: string | null): boolean {
    const [now, setNow] = useState(() => Date.now());
    const deadline = availableAt ? Date.parse(availableAt) : Number.NaN;
    const available = Number.isNaN(deadline) || deadline <= now;

    useEffect(() => {
        if (available) {
            return;
        }

        const interval = window.setInterval(() => setNow(Date.now()), 1_000);

        return () => window.clearInterval(interval);
    }, [available]);

    return available;
}

function Field({
    label,
    error,
    children,
}: {
    label: string;
    error?: string;
    children: ReactElement<{
        id?: string;
        "aria-invalid"?: boolean;
        "aria-describedby"?: string;
    }>;
}) {
    const id = useId();
    const errorId = `${id}-error`;

    return (
        <label className="block text-sm font-medium" htmlFor={id}>
            {label}
            {cloneElement(children, {
                id,
                "aria-invalid": Boolean(error),
                "aria-describedby": error ? errorId : undefined,
            })}
            {error && (
                <span
                    id={errorId}
                    role="alert"
                    className="mt-1 block text-sm text-rose-700"
                >
                    {error}
                </span>
            )}
        </label>
    );
}
