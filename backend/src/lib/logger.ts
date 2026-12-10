import pino from "pino";
import { config } from "../config.js";

export const logger = pino({
  level: config.LOG_LEVEL,
  redact: ["password", "*.password", "password_hash", "*.password_hash", "token", "*.token"],
});
