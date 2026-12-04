import { defineConfig } from '@playwright/test';
export default defineConfig({testDir:'./tests/e2e',workers:1,reporter:'list',use:{baseURL:process.env.ROKI_SMOKE_URL||'http://127.0.0.1:8787',browserName:'chromium',channel:'msedge',headless:true,screenshot:'only-on-failure'},outputDir:'storage/framework/testing/browser-results'});
