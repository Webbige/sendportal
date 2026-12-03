{{--
    Shared content editor for Templates / Campaigns.

    Modes:
      - Unlayer: drag-and-drop embed; on save exports HTML + design JSON
      - HTML: plain textarea (raw HTML paste); on save updates content only
        and leaves unlayer_design unchanged so you can switch back

    Expected variables:
      - $content: existing HTML (string|null)
      - $design: existing Unlayer design JSON (string|array|null)
--}}

@php
    $projectId = (int) config('unlayer.project_id');
    $editorHeight = config('unlayer.editor_height', '700px');
    $displayMode = config('unlayer.display_mode', 'email');

    $rawDesign = $design ?? null;
    if (is_string($rawDesign) && $rawDesign !== '') {
        $decodedDesign = json_decode($rawDesign, true);
        $initialDesign = json_last_error() === JSON_ERROR_NONE ? $decodedDesign : null;
    } elseif (is_array($rawDesign)) {
        $initialDesign = $rawDesign;
    } else {
        $initialDesign = null;
    }

    $hasDesign = $initialDesign !== null;
    $designFieldValue = old('unlayer_design', is_string($rawDesign) ? $rawDesign : ($rawDesign ? json_encode($rawDesign) : ''));
    $contentValue = old('content', $content ?? '');
@endphp

@push('css')
    <style>
        .editor-mode-toggle .btn.active {
            pointer-events: none;
        }

        #unlayer-editor-container {
            width: 100%;
            height: {{ $editorHeight }};
            min-height: 600px;
            border: 1px solid #dee2e6;
            background: #f8f9fa;
        }

        #id-field-content-html {
            min-height: 420px;
            font-family: SFMono-Regular, Menlo, Monaco, Consolas, "Liberation Mono", "Courier New", monospace;
            font-size: 0.875rem;
        }

        .editor-mode-note {
            font-size: 0.875rem;
            color: #6c757d;
        }
    </style>
@endpush

<div class="form-group row">
    <label class="control-label col-sm-2">{{ __('Editor') }}</label>
    <div class="col-sm-10">
        <div class="btn-group btn-group-sm editor-mode-toggle" role="group" aria-label="{{ __('Editor mode') }}">
            <button type="button" class="btn btn-outline-primary" data-editor-mode="unlayer" id="btn-mode-unlayer" @if($projectId <= 0) disabled @endif>
                {{ __('Unlayer') }}
            </button>
            <button type="button" class="btn btn-outline-primary" data-editor-mode="html" id="btn-mode-html">
                {{ __('HTML') }}
            </button>
        </div>
        @if ($projectId <= 0)
            <p class="editor-mode-note mt-2 mb-0">
                {{ __('Set UNLAYER_PROJECT_ID in your .env to enable the Unlayer drag-and-drop builder.') }}
            </p>
        @endif
    </div>
</div>

<div class="form-group row form-group-content" id="unlayer-mode-panel" hidden>
    <label class="control-label col-sm-2">{{ __('Email Builder') }}</label>
    <div class="col-sm-10">
        <div id="unlayer-editor-container"></div>
        <p class="editor-mode-note mt-2 mb-0">
            {{ __('Unlayer mode saves HTML for sending and design JSON so you can re-edit later.') }}
        </p>
    </div>
</div>

<div class="form-group row form-group-content" id="html-mode-panel" hidden>
    <label for="id-field-content-html" class="control-label col-sm-2">{{ __('Content') }}</label>
    <div class="col-sm-10">
        <textarea id="id-field-content-html" class="form-control" name="content" cols="50" rows="20">{{ $contentValue }}</textarea>
        <p class="editor-mode-note mt-2 mb-0">
            {{ __('HTML mode saves the textarea into content only. Existing Unlayer design JSON is left unchanged so you can switch back; it is not updated from pasted HTML.') }}
        </p>
    </div>
</div>

<textarea id="id-field-unlayer-design" class="d-none" name="unlayer_design" aria-hidden="true">{{ $designFieldValue }}</textarea>
<input type="hidden" name="editor_mode" id="id-field-editor-mode" value="unlayer">

@push('js')
    @if ($projectId > 0)
        <script src="https://editor.unlayer.com/embed.js"></script>
    @endif
    <script>
        (function () {
            var projectId = {{ $projectId }};
            var hasDesign = @json($hasDesign);
            var initialDesign = @json($initialDesign);
            var contentField = document.getElementById('id-field-content-html');
            var designField = document.getElementById('id-field-unlayer-design');
            var modeField = document.getElementById('id-field-editor-mode');
            var form = contentField ? contentField.closest('form') : null;
            var unlayerPanel = document.getElementById('unlayer-mode-panel');
            var htmlPanel = document.getElementById('html-mode-panel');
            var btnUnlayer = document.getElementById('btn-mode-unlayer');
            var btnHtml = document.getElementById('btn-mode-html');
            var storageKey = 'sendportal-editor-mode:' + (form && form.getAttribute('action') ? form.getAttribute('action') : window.location.pathname);
            var currentMode = null;
            var unlayerReady = false;
            var unlayerInitialized = false;
            var submitting = false;

            function rememberedMode() {
                try {
                    return window.localStorage.getItem(storageKey);
                } catch (e) {
                    return null;
                }
            }

            function rememberMode(mode) {
                try {
                    window.localStorage.setItem(storageKey, mode);
                } catch (e) {
                    // ignore quota / private mode
                }
            }

            function defaultMode() {
                if (!projectId) {
                    return 'html';
                }

                if (hasDesign) {
                    return 'unlayer';
                }

                var remembered = rememberedMode();
                if (remembered === 'unlayer' || remembered === 'html') {
                    return remembered;
                }

                return 'unlayer';
            }

            function setToggleState(mode) {
                [btnUnlayer, btnHtml].forEach(function (btn) {
                    if (!btn) {
                        return;
                    }
                    var active = btn.getAttribute('data-editor-mode') === mode;
                    btn.classList.toggle('active', active);
                    btn.classList.toggle('btn-primary', active);
                    btn.classList.toggle('btn-outline-primary', !active);
                });
            }

            function ensureUnlayer() {
                if (!projectId || unlayerInitialized || typeof unlayer === 'undefined') {
                    return;
                }

                unlayerInitialized = true;

                unlayer.init({
                    id: 'unlayer-editor-container',
                    projectId: projectId,
                    displayMode: @json($displayMode),
                    mergeTags: [
                        { name: 'Email', value: '@{{email}}', sample: 'subscriber@example.com' },
                        { name: 'First Name', value: '@{{first_name}}', sample: 'Ada' },
                        { name: 'Last Name', value: '@{{last_name}}', sample: 'Lovelace' },
                        { name: 'Unsubscribe URL', value: '@{{unsubscribe_url}}', sample: 'https://example.com/unsubscribe' },
                        { name: 'Webview URL', value: '@{{webview_url}}', sample: 'https://example.com/webview' },
                        { name: 'Content (template slot)', value: '@{{content}}', sample: '' }
                    ]
                });

                unlayer.addEventListener('editor:ready', function () {
                    unlayerReady = true;
                    if (initialDesign) {
                        unlayer.loadDesign(initialDesign);
                    }
                });
            }

            function setMode(mode, options) {
                options = options || {};

                if (mode === 'unlayer' && !projectId) {
                    mode = 'html';
                }

                currentMode = mode;
                modeField.value = mode;
                setToggleState(mode);
                rememberMode(mode);

                if (mode === 'unlayer') {
                    htmlPanel.hidden = true;
                    unlayerPanel.hidden = false;
                    ensureUnlayer();
                } else {
                    unlayerPanel.hidden = true;
                    htmlPanel.hidden = false;

                    // Pull latest HTML from Unlayer into the textarea when leaving Unlayer,
                    // so the paste editor starts from what was on the canvas.
                    if (options.fromUnlayer && unlayerReady && typeof unlayer !== 'undefined') {
                        unlayer.exportHtml(function (data) {
                            if (data && typeof data.html === 'string') {
                                contentField.value = data.html;
                            }
                        });
                    }
                }
            }

            if (btnUnlayer) {
                btnUnlayer.addEventListener('click', function () {
                    setMode('unlayer');
                });
            }

            if (btnHtml) {
                btnHtml.addEventListener('click', function () {
                    setMode('html', { fromUnlayer: currentMode === 'unlayer' });
                });
            }

            setMode(defaultMode());

            if (!form) {
                return;
            }

            form.addEventListener('submit', function (event) {
                if (submitting) {
                    return;
                }

                // HTML mode: content textarea already has the value; keep design JSON as-is.
                if (currentMode !== 'unlayer') {
                    return;
                }

                if (!projectId || typeof unlayer === 'undefined') {
                    return;
                }

                event.preventDefault();

                unlayer.exportHtml(function (data) {
                    contentField.value = data.html || '';
                    designField.value = data.design ? JSON.stringify(data.design) : '';
                    submitting = true;

                    if (typeof form.requestSubmit === 'function') {
                        form.requestSubmit();
                    } else {
                        form.submit();
                    }
                });
            });
        })();
    </script>
@endpush
