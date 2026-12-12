/**
 * Entry point for the synthetic M1 auth & identity console (IAM-01 … IAM-05).
 *
 * Mounted by its own Vite input so the existing M0 mock preview at `/` stays untouched: the
 * console only ever renders where a route explicitly mounts it, and it degrades to an inert
 * "runtime unavailable" panel when `GET /api/v1/me` answers 404 (overlay off, or this page is not
 * served from the exact loopback APP_URL origin that RequireSyntheticRuntime demands).
 *
 * No storage of any kind is used here: the session lives only in the HttpOnly
 * `studentity_synthetic_m1` cookie and the CSRF value only in its encrypted cookie.
 */
import React from 'react';
import { createRoot } from 'react-dom/client';
import AuthConsole from './auth/AuthConsole';

const root = document.getElementById('app');
if (!root) throw new Error('Missing app root');
createRoot(root).render(<React.StrictMode><AuthConsole /></React.StrictMode>);
