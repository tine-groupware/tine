import fs from 'fs';
import path from 'path';
import {fileURLToPath} from "url";
import dotenv from 'dotenv';

const __filename = fileURLToPath(import.meta.url);
const __dirname = path.dirname(__filename);
// Precedence: real env vars (e.g. k8s) > .env.monitor > .env (dotenv never overrides existing vars)
dotenv.config({path: path.resolve(__dirname, '.env.monitor')});
dotenv.config({path: path.resolve(__dirname, '.env')});

const vendorRoot = path.resolve(__dirname, '../../tine20/vendor/metaways');

// jest silently falls back to wrong values (no tests found, CPU-based worker count) if these are missing
for (const name of ['TEST_DIR', 'TEST_WORKER']) {
    if (!process.env[name]) {
        throw new Error(`${name} is not set - define it in .env or the environment (see README "Configuration")`);
    }
}

export default {
    testEnvironment: 'node',
    reporters: ['default', '<rootDir>/jest.reporter.monitor.mjs'],
    globals: {
        browser: '',
        page: '',
    },
    roots: [
        "<rootDir>",
        ...(fs.existsSync(vendorRoot) ? [vendorRoot] : []),
    ],
    testMatch: [
        "**/" + process.env.TEST_DIR + "/monitor/**/*.test.js"
    ],
    testPathIgnorePatterns: [
        "node_modules"
    ],
    verbose: true,
    maxWorkers: process.env.TEST_WORKER,
    testTimeout: 60000,
    setupFilesAfterEnv: ["expect-puppeteer", "<rootDir>/setupTests.js"],
    // Helps resolve imports without .js extensions
    moduleNameMapper: {
        '^(\\.{1,2}/.*)\\.js$': '$1',
    },
};