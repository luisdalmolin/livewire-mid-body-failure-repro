# Livewire response-body failure reproduction

This is a minimal, deterministic reproduction of a Livewire v4 component becoming permanently unresponsive when an update response fails while its body is being read.

It uses stock Livewire v4.3.4. No Livewire source files are patched.

## The bug

Livewire catches a network error when the initial `fetch()` rejects. It does not catch a rejection from the later `response.text()` call.

That distinction matters because `fetch()` resolves as soon as response headers are available. The connection can still fail while the browser consumes the body. Chrome reports real failures of this kind as errors such as `net::ERR_QUIC_PROTOCOL_ERROR`, followed by `TypeError: Failed to fetch`.

When the body read rejects, Livewire never invokes the request failure or finish handlers. The component's message remains active, and later actions for the same component wait behind it indefinitely. The reproduction displays counters for both callbacks so this is visible without inspecting Livewire internals.

The relevant source in Livewire v4.3.4 is [`js/request/index.js`](https://github.com/livewire/livewire/blob/v4.3.4/js/request/index.js#L449-L526): the `try/catch` ends after `await responsePromise`, while `await response.text()` is outside it.

## Why this is distinct from existing reports

- [Discussion #6957](https://github.com/livewire/livewire/discussions/6957) and [discussion #7472](https://github.com/livewire/livewire/discussions/7472) reported the same permanent-freeze symptom for an outright `fetch()` rejection. [PR #7972](https://github.com/livewire/livewire/pull/7972), released in v3.4.7, fixed that path by wrapping `await fetch()` and running cleanup.
- [Issue #10424](https://github.com/livewire/livewire/issues/10424) and [PR #10456](https://github.com/livewire/livewire/pull/10456) concern a successful 200 response with a zero-byte body. In that case `response.text()` resolves and JSON parsing fails. In this reproduction, `response.text()` itself rejects, so the parse/error cleanup is never reached.

## Setup

```bash
git clone https://github.com/luisdalmolin/livewire-mid-body-failure-repro.git
cd livewire-mid-body-failure-repro
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate
php artisan serve
```

Open <http://127.0.0.1:8000> and open the browser console and Network panel.

No frontend build is required for the manual reproduction.

## Manual reproduction

1. Click **Arm next response failure**.
2. Click **Increment on server**.
3. The real Livewire POST completes first. The fault injector then returns a synthetic `Response` that provides half of that valid response and errors its `ReadableStream`.
4. Observe `TypeError: Failed to fetch` in the console. The loading indicator stays visible, the browser still displays count `0`, and the request counter displays `1`.
5. Click **Ping component again**.
6. Observe that no second Livewire POST is sent. The request counter remains `1` and the ping count remains `0`.
7. Reload the page.
8. The persisted count is now `1`, proving the Increment action completed on the server even though its response was lost.

The fault injector lives entirely inside [`resources/views/components/⚡repro.blade.php`](resources/views/components/%E2%9A%A1repro.blade.php). It consumes the genuine response before synthesizing the failing body, which removes network timing from the reproduction and proves the precise `response.text()` failure path.

## Automated reproduction

```bash
npm install
npx playwright install chromium
npm run test:repro
```

The Playwright test asserts all of the following:

- The page receives the body-read error.
- Livewire invokes neither `onFailure` nor `onFinish` and remains in its loading state.
- Clicking another action does not produce another update request.
- Reloading reveals the server-side action was committed.

## Expected behavior

A failure while reading a normal response body should enter Livewire's network-failure cleanup path and finish or cancel the affected request/messages. Later actions should not remain queued forever. Livewire's streamed-body handler already catches read failures and cancels the request; the normal `response.text()` path should provide equivalent cleanup.

Livewire should not automatically retry the original action: the server may have committed it before the response was lost, as this reproduction demonstrates. A default refresh prompt, or an interceptor hook that lets applications reconcile authoritative server state, would be safe recovery behavior.
