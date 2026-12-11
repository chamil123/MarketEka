import { describe, expect, it } from "vitest";
import { describeFailure } from "./errors";

const apiError = (error: Record<string, unknown>) => ({ error: { request_id: "01J", ...error } });

describe("reading API failures for a form", () => {
  it("puts a field's own message on that field", () => {
    const body = apiError({
      code: "otp_wrong",
      message: "The given data was invalid.",
      fields: { code: ["That code is not right. 2 tries left."] },
    });

    expect(describeFailure(body, "fallback", ["code"])).toEqual({
      code: "otp_wrong",
      message: "That code is not right. 2 tries left.",
      field: "code",
      retryAfter: undefined,
    });
  });

  it("keeps the general message, and the wait, when no expected field is named", () => {
    const body = apiError({ code: "too_many_requests", message: "Try again in 30 seconds.", retry_after: 30 });

    expect(describeFailure(body, "fallback", ["phone"])).toEqual({
      code: "too_many_requests",
      message: "Try again in 30 seconds.",
      field: undefined,
      retryAfter: 30,
    });
  });

  it("falls back to the dictionary for anything that is not an ApiError", () => {
    expect(describeFailure("<html>502</html>", "Something went wrong.")).toEqual({ code: "unknown", message: "Something went wrong." });
    expect(describeFailure(undefined, "Something went wrong.").code).toBe("unknown");
  });
});
