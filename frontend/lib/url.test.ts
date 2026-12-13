import { describe, expect, it } from "vitest";
import { jsonLd } from "./json-ld";
import { safeHref, videoEmbedUrl } from "./url";

describe("safeHref", () => {
  it("allows site paths, https, mailto and tel", () => {
    expect(safeHref("/baby/")).toBe("/baby/");
    expect(safeHref("https://example.com/a")).toBe("https://example.com/a");
    expect(safeHref("mailto:hello@example.com")).toBe("mailto:hello@example.com");
    expect(safeHref("tel:+8801700000000")).toBe("tel:+8801700000000");
  });

  it("refuses script, plain http and protocol-relative links", () => {
    expect(safeHref("javascript:alert(1)")).toBeNull();
    expect(safeHref(" JavaScript:alert(1)")).toBeNull();
    expect(safeHref("data:text/html,x")).toBeNull();
    expect(safeHref("http://example.com")).toBeNull();
    expect(safeHref("//evil.example")).toBeNull();
    expect(safeHref("/\\evil.example")).toBeNull();
    expect(safeHref("")).toBeNull();
    expect(safeHref(null)).toBeNull();
  });
});

describe("videoEmbedUrl", () => {
  it("turns YouTube and Vimeo links into embed URLs", () => {
    expect(videoEmbedUrl("https://www.youtube.com/watch?v=dQw4w9WgXcQ")).toBe(
      "https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ",
    );
    expect(videoEmbedUrl("https://youtu.be/dQw4w9WgXcQ")).toBe("https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ");
    expect(videoEmbedUrl("https://youtube.com/shorts/dQw4w9WgXcQ")).toBe(
      "https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ",
    );
    expect(videoEmbedUrl("https://vimeo.com/76979871")).toBe("https://player.vimeo.com/video/76979871?dnt=1");
  });

  it("refuses other hosts and odd ids", () => {
    expect(videoEmbedUrl("https://evil.example/watch?v=dQw4w9WgXcQ")).toBeNull();
    expect(videoEmbedUrl("http://youtu.be/dQw4w9WgXcQ")).toBeNull();
    expect(videoEmbedUrl("https://www.youtube.com/watch?v=x\"><script>")).toBeNull();
  });
});

describe("jsonLd", () => {
  it("escapes < so a value cannot close the script element", () => {
    expect(jsonLd({ a: "</script><script>x" })).not.toContain("</script");
  });
});
