import { describe, expect, it, vi } from "vitest";
import { joinThrough, socketOptions } from "./ChatLive";

const live = { key: "app-key", host: "ws.marketeka.com", port: 443, scheme: "https" as const, channel: "chat.01M8FZX2RVG0TVW4JPENH73C27" };

describe("live chat (K-4-01 part 2)", () => {
  it("connects to our own server only: wss, no statistics, no other transport", () => {
    const options = socketOptions(live, () => undefined);

    expect(options).toMatchObject({ wsHost: "ws.marketeka.com", wsPort: 443, wssPort: 443, forceTLS: true, enabledTransports: ["wss"], disableStats: true });
    expect(socketOptions({ ...live, host: "127.0.0.1", port: 8080, scheme: "http" }, () => undefined)).toMatchObject({ forceTLS: false, enabledTransports: ["ws"] });
  });

  it("joins the member's channel through the API, and passes on a refusal", async () => {
    const POST = vi.fn().mockResolvedValueOnce({ data: { auth: "app-key:signature" } }).mockResolvedValueOnce({ data: undefined, error: { error: { code: "forbidden" } } });
    const join = joinThrough({ POST } as never);

    const first = await new Promise<unknown[]>((resolve) => join({ socketId: "123.456", channelName: "private-chat.x" }, (...args) => resolve(args)));
    expect(POST).toHaveBeenCalledWith("/broadcasting/auth", { body: { socket_id: "123.456", channel_name: "private-chat.x" } });
    expect(first).toEqual([null, { auth: "app-key:signature" }]);

    const second = await new Promise<unknown[]>((resolve) => join({ socketId: "123.456", channelName: "private-chat.y" }, (...args) => resolve(args)));
    expect(second[0]).toBeInstanceOf(Error);
    expect(second[1]).toBeNull();
  });
});
