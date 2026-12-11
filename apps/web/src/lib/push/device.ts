/**
 * This browser and alerts by web push (K-4-13): whether it can show them, and its subscription,
 * made with the API's public key through the service worker (`public/sw.js`). The API decides
 * what is pushed; the browser only holds the subscription.
 */

/** What this browser allows: no web push at all, blocked by the member, not asked yet, or allowed. */
export type PushSupport = "unsupported" | "blocked" | "ask" | "allowed";

type Browser = {
  isSecureContext?: boolean;
  navigator?: Partial<Pick<Navigator, "serviceWorker">>;
  PushManager?: unknown;
  Notification?: { permission: NotificationPermission };
};

export function pushSupport(browser: Browser = globalThis as Browser): PushSupport {
  if (!browser.isSecureContext || !browser.navigator?.serviceWorker || !browser.PushManager || !browser.Notification) return "unsupported";
  const permission = browser.Notification.permission;
  return permission === "denied" ? "blocked" : permission === "granted" ? "allowed" : "ask";
}

/** A base64url key (as the API gives it) as the bytes `applicationServerKey` wants. */
export function keyBytes(key: string): Uint8Array<ArrayBuffer> {
  const base64 = key.replace(/-/g, "+").replace(/_/g, "/") + "=".repeat((4 - (key.length % 4)) % 4);
  const text = atob(base64);
  const bytes = new Uint8Array(new ArrayBuffer(text.length));
  for (let i = 0; i < text.length; i++) bytes[i] = text.charCodeAt(i);
  return bytes;
}

/** The subscription as the API takes it, or null when the browser left out a part. */
export function subscriptionBody(subscription: PushSubscriptionJSON): { endpoint: string; keys: { p256dh: string; auth: string } } | null {
  const { endpoint, keys } = subscription;
  return endpoint && keys?.p256dh && keys.auth ? { endpoint, keys: { p256dh: keys.p256dh, auth: keys.auth } } : null;
}

/** This browser's subscription, if it has one. */
export async function deviceSubscription(): Promise<PushSubscription | null> {
  const registration = await navigator.serviceWorker.getRegistration("/");
  return registration ? registration.pushManager.getSubscription() : null;
}

/**
 * Subscribes this browser with our key, through the service worker. Any earlier subscription goes
 * first: it may hold an older key, and the API keeps one subscription a device anyway.
 */
export async function subscribeDevice(key: string): Promise<PushSubscriptionJSON> {
  await navigator.serviceWorker.register("/sw.js", { scope: "/", updateViaCache: "none" });
  const registration = await navigator.serviceWorker.ready;
  await (await registration.pushManager.getSubscription())?.unsubscribe();
  const subscription = await registration.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: keyBytes(key) });
  return subscription.toJSON();
}

export async function unsubscribeDevice(): Promise<void> {
  await (await deviceSubscription())?.unsubscribe();
}
