/** Shown while an editor previews unpublished Appearance changes (draft mode). */
export function PreviewBar() {
  return (
    <div role="status" className="sticky top-0 z-50 bg-warning px-4 py-2 text-center text-sm font-semibold text-white">
      Preview: you are seeing unpublished Appearance changes. Visitors still see the published version.
      <form action="/api/preview/exit/" method="post" className="ml-3 inline">
        <button type="submit" className="rounded-ctl bg-white/20 px-3 py-1 underline hover:bg-white/30">
          Exit preview
        </button>
      </form>
    </div>
  );
}
