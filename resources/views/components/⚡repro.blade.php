<?php

use Livewire\Component;

new class extends Component
{
    public int $persistedCount = 0;

    public int $pings = 0;

    public function mount(): void
    {
        $this->persistedCount = (int) session('repro.persisted_count', 0);
    }

    public function increment(): void
    {
        $this->persistedCount++;

        session(['repro.persisted_count' => $this->persistedCount]);
    }

    public function ping(): void
    {
        $this->pings++;
    }

    public function resetDemo(): void
    {
        session()->forget('repro.persisted_count');

        $this->persistedCount = 0;
        $this->pings = 0;
    }
};
?>

<div style="max-width: 52rem; margin: 3rem auto; padding: 0 1.5rem;">
    <h1>Livewire response-body failure reproduction</h1>

    <p>
        This deliberately lets a Livewire action finish on the server, then returns
        a synthetic response whose body stream fails halfway through.
    </p>

    <div style="background: white; border: 1px solid #cbd5e1; border-radius: .75rem; padding: 1.5rem; margin: 1.5rem 0;">
        <p>
            Persisted server count:
            <strong data-testid="persisted-count">{{ $persistedCount }}</strong>
        </p>

        <p>
            Successful pings:
            <strong data-testid="ping-count">{{ $pings }}</strong>
        </p>

        <p>
            Livewire update requests observed by the injector:
            <strong id="observed-request-count">0</strong>
        </p>

        <p>
            Livewire <code>onFailure</code> callbacks:
            <strong id="failure-callback-count">0</strong>
        </p>

        <p>
            Livewire <code>onFinish</code> callbacks:
            <strong id="finish-callback-count">0</strong>
        </p>

        <p id="injector-status" role="status">Not armed</p>

        <div style="display: flex; flex-wrap: wrap; gap: .75rem; margin-top: 1rem;">
            <button type="button" id="arm-failure" style="padding: .6rem 1rem;">
                1. Arm next response failure
            </button>

            <button type="button" wire:click="increment" data-testid="increment" style="padding: .6rem 1rem;">
                2. Increment on server
            </button>

            <button type="button" wire:click="ping" data-testid="ping" style="padding: .6rem 1rem;">
                3. Ping component again
            </button>

            <button type="button" wire:click="resetDemo" data-testid="reset" style="padding: .6rem 1rem;">
                Reset
            </button>
        </div>

        <p wire:loading style="color: #b45309;" data-testid="loading">
            Livewire still considers a message active…
        </p>
    </div>

    <ol>
        <li>Open DevTools and click <strong>Arm next response failure</strong>.</li>
        <li>Click <strong>Increment on server</strong>.</li>
        <li>Wait for the simulated body-read error in the console.</li>
        <li>Click <strong>Ping component again</strong>. No second POST is sent.</li>
        <li>Reload. The persisted count becomes 1, proving the first action completed server-side.</li>
    </ol>

    @script
    <script>
        const armButton = document.getElementById('arm-failure');
        const status = document.getElementById('injector-status');
        const requestCount = document.getElementById('observed-request-count');
        const failureCallbackCount = document.getElementById('failure-callback-count');
        const finishCallbackCount = document.getElementById('finish-callback-count');

        const nativeFetch = window.fetch.bind(window);
        let armed = false;
        let observedLivewireRequests = 0;
        let failureCallbacks = 0;
        let finishCallbacks = 0;

        Livewire.interceptRequest(({ onFailure, onFinish }) => {
            onFailure(() => {
                failureCallbacks++;
                failureCallbackCount.textContent = String(failureCallbacks);
            });

            onFinish(() => {
                finishCallbacks++;
                finishCallbackCount.textContent = String(finishCallbacks);
            });
        });

        const requestDetails = (input, init) => {
            const inputUrl = typeof input === 'string'
                ? input
                : input instanceof URL
                    ? input.href
                    : input.url;

            return {
                method: (init?.method ?? (input instanceof Request ? input.method : 'GET')).toUpperCase(),
                url: new URL(inputUrl, window.location.origin),
            };
        };

        window.fetch = async (input, init) => {
            const details = requestDetails(input, init);
            const isLivewireUpdate = details.method === 'POST'
                && /\/livewire(?:-[a-f0-9]+)?\/update$/.test(details.url.pathname);

            if (isLivewireUpdate) {
                observedLivewireRequests++;
                requestCount.textContent = String(observedLivewireRequests);
            }

            const response = await nativeFetch(input, init);

            if (! armed || ! isLivewireUpdate) {
                return response;
            }

            armed = false;
            status.textContent = 'The server replied; its response body will now fail halfway through.';

            // Consuming the real response first makes the reproduction deterministic:
            // the PHP action and session write have completed before Livewire receives
            // the synthetic response below.
            const completeBody = await response.text();
            const bytes = new TextEncoder().encode(completeBody);
            const halfway = Math.max(1, Math.floor(bytes.length / 2));

            return new Response(new ReadableStream({
                start(controller) {
                    controller.enqueue(bytes.slice(0, halfway));

                    window.setTimeout(() => {
                        controller.error(new TypeError('Simulated connection loss while reading the response body'));
                        status.textContent = 'Response body failed. Try Ping; the request count should remain at 1.';
                    }, 50);
                },
            }), {
                status: response.status,
                statusText: response.statusText,
                headers: { 'Content-Type': 'application/json' },
            });
        };

        armButton.addEventListener('click', () => {
            armed = true;
            status.textContent = 'Armed. The next Livewire update response will fail mid-body.';
        });
    </script>
    @endscript
</div>
