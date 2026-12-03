{{--
    Shared Unlayer embed for SendPortal template/campaign content editing.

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

    $designFieldValue = old('unlayer_design', is_string($rawDesign) ? $rawDesign : ($rawDesign ? json_encode($rawDesign) : ''));
@endphp

@push('css')
    <style>
        .unlayer-editor-wrap {
            min-height: {{ $editorHeight }};
        }

        #unlayer-editor-container {
            width: 100%;
            height: {{ $editorHeight }};
            min-height: 600px;
            border: 1px solid #dee2e6;
            background: #f8f9fa;
        }

        .unlayer-fallback-note {
            font-size: 0.875rem;
            color: #6c757d;
        }
    </style>
@endpush

<div class="form-group row form-group-content unlayer-editor-wrap">
    <label class="control-label col-sm-2">{{ __('Email Builder') }}</label>
    <div class="col-sm-10">
        @if ($projectId <= 0)
            <div class="alert alert-warning mb-2">
                {{ __('Set UNLAYER_PROJECT_ID in your .env to enable the Unlayer drag-and-drop builder.') }}
            </div>
        @endif

        <div id="unlayer-editor-container"></div>

        <p class="unlayer-fallback-note mt-2 mb-0">
            {{ __('Design is saved as HTML for sending, plus Unlayer JSON so you can re-edit later.') }}
        </p>
    </div>
</div>

<textarea id="id-field-content" class="d-none" name="content" aria-hidden="true">{{ old('content', $content ?? '') }}</textarea>
<textarea id="id-field-unlayer-design" class="d-none" name="unlayer_design" aria-hidden="true">{{ $designFieldValue }}</textarea>

@push('js')
    <script src="https://editor.unlayer.com/embed.js"></script>
    <script>
        (function () {
            var projectId = {{ $projectId }};
            var initialDesign = @json($initialDesign);
            var form = document.getElementById('id-field-content').closest('form');
            var contentField = document.getElementById('id-field-content');
            var designField = document.getElementById('id-field-unlayer-design');
            var submitting = false;

            if (!projectId) {
                return;
            }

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
                if (initialDesign) {
                    unlayer.loadDesign(initialDesign);
                }
            });

            if (!form) {
                return;
            }

            form.addEventListener('submit', function (event) {
                if (submitting) {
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
