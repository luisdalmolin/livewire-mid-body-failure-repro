## Livewire version

v4.3.4

## Laravel version

v13.23.0

## PHP version

8.5.8

## Browser and operating system

Chrome on macOS. The deterministic reproduction also runs in Playwright Chromium.

## Describe the issue you're experiencing

A Livewire component becomes permanently unresponsive when `fetch()` resolves with a `Response`, but consuming that response's body rejects because the connection is lost after response headers arrive.

`sendRequest()` catches only `await responsePromise`. The normal `await response.text()` executes after that catch with no equivalent cleanup. For a non-streamed response-body failure:

1. The request/message failure handlers are not invoked.
2. The finish handlers are not invoked.
3. The message remains in `activeMessages`.
4. Later actions for the same component are deferred behind that message indefinitely.
5. The component recovers only after a full-page reload.

This was observed with Chrome reporting `net::ERR_QUIC_PROTOCOL_ERROR` for `/livewire/update`, followed by `Uncaught (in promise) TypeError: Failed to fetch`.

This is related to, but distinct from:

- #6957 / #7472 / #7972: `fetch()` itself rejects. That path is now caught and cleaned up.
- #10424 / #10456: `response.text()` resolves to an empty string. That reaches JSON parsing/error handling. Here, `response.text()` rejects, so those handlers are never reached.

Automatically retrying the action would be unsafe because the server may have completed it before the response was lost. The reproduction persists a counter server-side and shows it changed only after reload.

Reproduction repository: https://github.com/luisdalmolin/livewire-mid-body-failure-repro

## Code snippets to reproduce the issue

The repository contains a stock v4.3.4 single-file component with a controlled fault injector. The injector:

1. Allows the genuine Livewire update request and response to complete.
2. Reads the genuine response fully, proving the server action completed.
3. Returns Livewire a synthetic `Response` whose `ReadableStream` emits half the body and then errors.

Core injector:

```js
const response = await nativeFetch(input, init)
const completeBody = await response.text()
const bytes = new TextEncoder().encode(completeBody)
const halfway = Math.max(1, Math.floor(bytes.length / 2))

return new Response(new ReadableStream({
    start(controller) {
        controller.enqueue(bytes.slice(0, halfway))

        setTimeout(() => {
            controller.error(new TypeError('Simulated connection loss while reading the response body'))
        }, 50)
    },
}), {
    status: response.status,
    headers: { 'Content-Type': 'application/json' },
})
```

Steps:

1. Start the repository and open `/` with DevTools visible.
2. Click **Arm next response failure**.
3. Click **Increment on server**.
4. Observe `TypeError: Failed to fetch`; the loading state remains active.
5. Click **Ping component again**.
6. Observe that no second `/livewire/update` request is sent.
7. Reload and observe the persisted count changed from 0 to 1, proving the first action committed server-side.

The repository also includes a Playwright test that performs and verifies the entire sequence.

## How do you expect it to work?

Failures while consuming normal response bodies should invoke network-failure cleanup and finish or cancel the affected request/messages so later actions are not permanently blocked. Livewire's streamed-response handler already catches reader failures and cancels the request; the normal response path should provide equivalent cleanup.

The original action should not be retried automatically because its server-side result is unknown. A refresh prompt similar to the proposed handling in #10456, or an interceptor hook allowing an application to reconcile authoritative server state, would be safe behavior.
