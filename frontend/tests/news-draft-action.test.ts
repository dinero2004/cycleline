import { beforeEach, describe, expect, it, vi } from "vitest";

const { backendFetch, generateNewsDraft } = vi.hoisted(() => ({ backendFetch: vi.fn(), generateNewsDraft: vi.fn() }));

vi.mock("next/cache", () => ({ revalidatePath: vi.fn() }));
vi.mock("next/headers", () => ({ headers: vi.fn() }));
vi.mock("next/navigation", () => ({ redirect: vi.fn() }));
vi.mock("@/auth", () => ({ auth: async () => ({ accessToken: "tok" }), signOut: vi.fn() }));
vi.mock("@/lib/backend", async () => {
  const actual = await vi.importActual<typeof import("@/lib/backend")>("@/lib/backend");
  return { ...actual, backendFetch };
});
vi.mock("@/lib/news-draft", async () => {
  const actual = await vi.importActual<typeof import("@/lib/news-draft")>("@/lib/news-draft");
  return { ...actual, generateNewsDraft };
});

import { generateNewsDraftAction } from "@/app/actions";
import { BackendError } from "@/lib/backend";
import { DraftError } from "@/lib/news-draft";

const input = { topic: "spring maintenance", category: "Gear" };

beforeEach(() => {
  backendFetch.mockReset().mockResolvedValue({});
  generateNewsDraft.mockReset();
});

describe("generateNewsDraftAction", () => {
  it("rejects non-admins before calling the model", async () => {
    backendFetch.mockRejectedValue(new BackendError("Administrator access is required.", 403));
    const result = await generateNewsDraftAction(input);
    expect(result).toEqual({ ok: false, message: "Not allowed." });
    expect(generateNewsDraft).not.toHaveBeenCalled();
  });

  it("returns the draft with status draft for admins", async () => {
    generateNewsDraft.mockResolvedValue({ title: "T", excerpt: "E", body: "B", category: "Gear" });
    const result = await generateNewsDraftAction(input);
    expect(result.ok).toBe(true);
    expect(result.draft).toMatchObject({ title: "T", category: "Gear", status: "draft" });
    expect(backendFetch).toHaveBeenCalledWith("admin/news?limit=1", { token: "tok" });
  });

  it("passes draft errors through as messages", async () => {
    generateNewsDraft.mockRejectedValue(new DraftError("AI drafting is not set up."));
    expect(await generateNewsDraftAction(input)).toEqual({ ok: false, message: "AI drafting is not set up." });
  });

  it("rejects invalid input", async () => {
    const result = await generateNewsDraftAction({ topic: "x", category: "Nope" });
    expect(result.ok).toBe(false);
    expect(generateNewsDraft).not.toHaveBeenCalled();
  });
});
