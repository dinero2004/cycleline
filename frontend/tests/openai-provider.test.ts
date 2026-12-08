import { afterEach, describe, expect, it, vi } from "vitest";
import { createOpenAICompatibleProvider } from "@/lib/ai/providers/openai-compatible";

afterEach(() => vi.unstubAllGlobals());

describe("openai-compatible provider", () => {
  it("omits the tools key when there are no tools", async () => {
    const sse = 'data: {"choices":[{"delta":{"content":"hi"},"finish_reason":"stop"}]}\n\ndata: [DONE]\n\n';
    const fetchMock = vi.fn(async () => new Response(sse));
    vi.stubGlobal("fetch", fetchMock);

    const session = createOpenAICompatibleProvider({ baseUrl: "http://llm.test/v1" }).createSession("sys", []);
    session.addUser("x");
    await session.step(() => {}, new AbortController().signal);

    const init = (fetchMock.mock.calls[0] as unknown as [string, RequestInit])[1];
    expect(JSON.parse(init.body as string)).not.toHaveProperty("tools");
  });
});
