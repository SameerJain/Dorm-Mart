import { useEffect, useRef, useState } from "react";
import { Elements, PaymentElement, useElements, useStripe } from "@stripe/react-stripe-js";
import { API_BASE } from "../../../utils/apiConfig";
import { csrfPostJson } from "../../../utils/apiClient";
import { useModalFocus } from "../../../hooks/useModalFocus";

export default function ElectronicPaymentModal({ onClose, onStatusChange, scheduledRequestId }) {
  const [setup, setSetup] = useState(null);
  const [stripePromise, setStripePromise] = useState(null);
  const [error, setError] = useState("");
  const panelRef = useRef(null);
  useModalFocus(panelRef, { onClose });

  useEffect(() => {
    let cancelled = false;
    csrfPostJson(`${API_BASE}/payments/create_intent.php`, {
        scheduled_request_id: scheduledRequestId,
      })
      .then(async (result) => {
        if (cancelled) return;
        const data = result?.data;
        if (data?.is_mock) {
          setSetup(data);
          return;
        }
        if (!data?.client_secret || !data?.publishable_key) throw new Error("Payment could not be prepared.");
        const stripeModule = await import("@stripe/stripe-js");
        if (cancelled) return;
        const stripe = await stripeModule.loadStripe(data.publishable_key, {
          stripeAccount: data.connected_account_id,
        });
        if (cancelled) return;
        if (!stripe) throw new Error("Payment could not be prepared. Please try again.");
        setSetup(data);
        setStripePromise(stripe);
      })
      .catch((setupError) => {
        if (!cancelled) setError(setupError.message || "Payment could not be prepared.");
      });
    return () => {
      cancelled = true;
    };
  }, [scheduledRequestId]);

  return (
    <div className="fixed inset-0 z-70 flex items-center justify-center bg-black/60 p-4" ref={panelRef} role="dialog" aria-modal="true" aria-labelledby="electronic-payment-title">
      <div className="max-h-[90dvh] w-full max-w-lg overflow-y-auto overscroll-contain rounded-2xl bg-white shadow-2xl dark:bg-gray-800">
        <div className="flex items-start justify-between border-b border-gray-200 p-5 dark:border-gray-700">
          <div>
            <h2 id="electronic-payment-title" className="text-xl font-bold text-gray-900 dark:text-gray-100">{setup?.is_mock ? "Demo transaction" : "Make an Electronic Payment"}</h2>
            {setup && <p className="mt-1 text-sm text-gray-600 dark:text-gray-300">{setup.is_mock ? "Demo amount" : "Pay"}: ${(setup.amount_cents / 100).toFixed(2)} USD{setup.is_mock ? "" : " directly to the seller"}.</p>}
          </div>
          <button type="button" onClick={onClose} aria-label="Close payment" className="rounded-lg p-2 coarse:min-h-[44px] coarse:min-w-[44px] text-gray-500 hover:bg-gray-100 focus:outline-hidden focus:ring-2 focus:ring-blue-500 dark:hover:bg-gray-700">✕</button>
        </div>
        <div className="p-5">
          {setup?.is_test_mode && <p className="mb-4 rounded-lg bg-amber-100 px-3 py-2 text-sm font-semibold text-amber-900 dark:bg-amber-900/40 dark:text-amber-100">Test Mode: no real money will move.</p>}
          {setup?.is_mock && <MockPaymentForm scheduledRequestId={scheduledRequestId} onStatusChange={onStatusChange} />}
          {error && <p role="alert" className="rounded-lg bg-red-50 p-3 text-sm text-red-700 dark:bg-red-950/30 dark:text-red-300">{error}</p>}
          {!setup && !error && <p className="text-sm text-gray-500">Preparing secure payment…</p>}
          {setup && stripePromise && (
            <Elements stripe={stripePromise} options={{ clientSecret: setup.client_secret, appearance: { theme: "stripe" } }}>
              <PaymentForm cutoff={setup.window_ends_at} onClose={onClose} onStatusChange={onStatusChange} />
            </Elements>
          )}
        </div>
      </div>
    </div>
  );
}

function MockPaymentForm({ scheduledRequestId, onStatusChange }) {
  const [submitting, setSubmitting] = useState(false);
  const [completed, setCompleted] = useState(false);
  const [error, setError] = useState("");

  async function submit() {
    if (submitting || completed) return;
    setSubmitting(true);
    setError("");
    try {
      const result = await csrfPostJson(`${API_BASE}/payments/mock_confirm.php`, {
        scheduled_request_id: scheduledRequestId,
      });
      if (!result?.data?.completed) throw new Error("Demo transaction could not be completed.");
      setCompleted(true);
      await onStatusChange();
    } catch (submitError) {
      setError(submitError.message || "Demo transaction could not be completed.");
    } finally {
      setSubmitting(false);
    }
  }

  return (
    <div className="space-y-4">
      <p className="rounded-lg bg-amber-100 p-3 text-sm font-semibold text-amber-900 dark:bg-amber-900/40 dark:text-amber-100">This is a demo transaction. No real money is charged or transferred, and no card details are needed.</p>
      {completed && <p role="status" className="text-sm text-emerald-700 dark:text-emerald-300">Demo transaction completed. Your demo receipt is ready.</p>}
      {error && <p role="alert" className="text-sm text-red-700 dark:text-red-300">{error}</p>}
      <button type="button" onClick={submit} disabled={submitting || completed} className="rounded-lg bg-blue-600 px-4 py-2 text-sm font-semibold text-white hover:bg-blue-700 disabled:opacity-60">{completed ? "Completed" : submitting ? "Completing..." : "Complete demo transaction"}</button>
    </div>
  );
}

function PaymentForm({ cutoff, onClose, onStatusChange }) {
  const stripe = useStripe();
  const elements = useElements();
  const [submitting, setSubmitting] = useState(false);
  const [message, setMessage] = useState("");

  async function submit(event) {
    event.preventDefault();
    if (!stripe || !elements || submitting) return;
    if (Date.now() >= new Date(cutoff).getTime()) {
      setMessage("The Payment Window has closed.");
      await onStatusChange();
      return;
    }
    setSubmitting(true);
    setMessage("");
    const result = await stripe.confirmPayment({
      elements,
      confirmParams: { return_url: `${window.location.origin}${window.location.pathname}#/app/chat` },
      redirect: "if_required",
    });
    if (result.error) {
      setMessage(result.error.message || "Payment was not completed. You can retry before the window closes.");
      setSubmitting(false);
      return;
    }
    setMessage("Payment submitted. Waiting for Stripe to verify completion…");
    await onStatusChange();
    setSubmitting(false);
  }

  return (
    <form onSubmit={submit} className="space-y-5">
      <PaymentElement options={{ layout: "tabs", wallets: { applePay: "auto", googlePay: "auto" } }} />
      {message && <p role="status" className="text-sm text-gray-700 dark:text-gray-200">{message}</p>}
      <div className="flex flex-wrap justify-end gap-3">
        <button type="button" onClick={onClose} className="rounded-lg border border-gray-300 px-4 py-2 coarse:min-h-[44px] text-sm font-semibold text-gray-700 hover:bg-gray-50 dark:border-gray-600 dark:text-gray-200 dark:hover:bg-gray-700">Cancel</button>
        <button type="submit" disabled={!stripe || submitting} className="rounded-lg bg-blue-600 px-4 py-2 coarse:min-h-[44px] text-sm font-semibold text-white hover:bg-blue-700 focus:outline-hidden focus:ring-2 focus:ring-blue-500 disabled:opacity-60">{submitting ? "Processing…" : "Pay Now"}</button>
      </div>
      <p className="text-xs leading-5 text-gray-500 dark:text-gray-400">Payment must succeed before the 30-minute cutoff. Stripe processes your payment details; Dorm Mart does not store card data or hold funds.</p>
    </form>
  );
}
