import type { browserApi } from "@/lib/api/browser";

type Api = ReturnType<typeof browserApi>;

/**
 * Tells the API that an ad's page was shown (K-4-16), for its seller's figures. The page is the
 * same for everyone and kept at the edge (K-3-18), so the browser reports it once the page is
 * shown. The API counts a visitor once a day and leaves out the seller and robots; nothing here
 * waits on it, and a failure is ignored.
 */
export async function reportView(api: Api, id: string): Promise<void> {
  try {
    await api.POST("/ads/{id}/view", { params: { path: { id } } });
  } catch {
    // No connection: this view is not counted.
  }
}
