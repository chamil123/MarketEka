/**
 * A new key for a message this device sends (K-4-02): 32 random hexadecimal digits. Sent with the
 * message and again with every retry, so the API stores it once however often the device had to
 * ask. Kept in its own file: the ad page's "Chat" box needs this, not the conversation's outbox.
 */
export function newKey(): string {
  const bytes = new Uint8Array(16);
  crypto.getRandomValues(bytes);
  return Array.from(bytes, (byte) => byte.toString(16).padStart(2, "0")).join("");
}
