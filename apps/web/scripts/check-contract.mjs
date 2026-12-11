// Fails when src/lib/api/schema.d.ts is not what apps/api/openapi.json generates today.
// The API side has the matching test (tests/Feature/Api/OpenApiContractTest.php), so a change on
// either side without the other breaks the build. Fix: `npm run api:types`, then `npm run typecheck`.
import { execFileSync } from "node:child_process";
import { mkdtempSync, readFileSync, rmSync } from "node:fs";
import { tmpdir } from "node:os";
import { dirname, join } from "node:path";
import { fileURLToPath } from "node:url";

const root = join(dirname(fileURLToPath(import.meta.url)), "..");
const spec = join(root, "..", "api", "openapi.json");
const committed = join(root, "src", "lib", "api", "schema.d.ts");
const dir = mkdtempSync(join(tmpdir(), "marketeka-contract-"));
const fresh = join(dir, "schema.d.ts");

try {
  execFileSync(process.execPath, [join(root, "node_modules", "openapi-typescript", "bin", "cli.js"), spec, "-o", fresh], {
    stdio: "pipe",
  });
  const normalise = (s) => s.replace(/\r\n/g, "\n");
  if (normalise(readFileSync(fresh, "utf8")) !== normalise(readFileSync(committed, "utf8"))) {
    console.error("API contract: src/lib/api/schema.d.ts is out of date with apps/api/openapi.json.");
    console.error("Run `npm run api:types`, then `npm run typecheck` to see what the change breaks.");
    process.exit(1);
  }
  console.log("API contract: types match apps/api/openapi.json");
} finally {
  rmSync(dir, { recursive: true, force: true });
}
