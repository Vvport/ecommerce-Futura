import { migrate } from "./migrate.js";
import { pool } from "./index.js";

await migrate();
await pool.end();
console.log("Migrações aplicadas.");
