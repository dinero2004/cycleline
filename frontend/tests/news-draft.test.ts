import { describe, expect, it } from "vitest";
import { DraftError, generateNewsDraft, parseDraftJson } from "@/lib/news-draft";
import type { AssistantProvider, ModelTurn } from "@/lib/ai/providers/types";

const body = Array(3).fill("Check your tyres, brakes and lights before each ride.").join(" ");
const valid = {
  title: "Spring maintenance checks",
  excerpt: "A short, practical checklist to get your bike ready for the season.",
  body,
};

function provider(result: Partial<ModelTurn> | Error): AssistantProvider {
  return {
    name: "fake",
    createSession: () => ({
      addUser() {},
      addToolResults() {},
      async step() {
        if (result instanceof Error) throw result;
        return { text: "", toolCalls: [], stop: "end", ...result };
      },
    }),
  };
}

const input = { topic: "spring maintenance", category: "Gear" };

describe("parseDraftJson", () => {
  it("reads plain JSON", () => {
    expect(parseDraftJson(JSON.stringify(valid))).toEqual(valid);
  });

  it("reads JSON in a code fence with prose around it", () => {
    const text = `Here you go:\n\`\`\`json\n${JSON.stringify(valid)}\n\`\`\`\nHope it helps.`;
    expect(parseDraftJson(text)).toEqual(valid);
  });

  it("rejects bad JSON and fields outside the backend limits", () => {
    expect(parseDraftJson("no json here")).toBeNull();
    expect(parseDraftJson("{not json}")).toBeNull();
    expect(parseDraftJson(JSON.stringify({ ...valid, title: "Hi" }))).toBeNull();
    expect(parseDraftJson(JSON.stringify({ ...valid, excerpt: "x".repeat(321) }))).toBeNull();
    expect(parseDraftJson(JSON.stringify({ ...valid, body: "short" }))).toBeNull();
  });
});

describe("generateNewsDraft", () => {
  it("returns the draft with the category the admin chose", async () => {
    const draft = await generateNewsDraft(input, provider({ text: JSON.stringify({ ...valid, category: "Safety" }) }));
    expect(draft).toEqual({ ...valid, category: "Gear" });
  });

  it("reports a missing provider", async () => {
    await expect(generateNewsDraft(input, null)).rejects.toThrow(new DraftError("AI drafting is not set up."));
  });

  it("reports provider failures and timeouts", async () => {
    await expect(generateNewsDraft(input, provider(new Error("boom")))).rejects.toThrow(
      "The AI service didn't respond. Try again.",
    );
  });

  it("treats truncated, refused and malformed output as unusable", async () => {
    const unusable = "The AI returned an unusable draft. Try again.";
    await expect(generateNewsDraft(input, provider({ text: JSON.stringify(valid), stop: "max_tokens" }))).rejects.toThrow(unusable);
    await expect(generateNewsDraft(input, provider({ text: "", stop: "refusal" }))).rejects.toThrow(unusable);
    await expect(generateNewsDraft(input, provider({ text: "not json" }))).rejects.toThrow(unusable);
  });
});
