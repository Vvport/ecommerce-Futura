import { bootstrap } from "./bootstrap.js";
import { createApp } from "./app.js";
import { config } from "./config.js";
import { logger } from "./lib/logger.js";

await bootstrap();
createApp().listen(config.PORT, () => logger.info({ port: config.PORT }, "API do Monitorly rodando"));
