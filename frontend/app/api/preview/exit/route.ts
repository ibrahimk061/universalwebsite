import { draftMode } from "next/headers";

/** POST /api/preview/exit/ — leaves draft mode (the "Exit preview" button). */
export async function POST(): Promise<Response> {
  (await draftMode()).disable();
  // Relative Location: correct behind a proxy, whatever host the request reached.
  return new Response(null, { status: 303, headers: { Location: "/" } });
}
