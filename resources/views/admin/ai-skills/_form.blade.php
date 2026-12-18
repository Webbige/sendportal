@php($skill = $skill ?? null)
@php($isCreate = $isCreate ?? false)

<div class="form-group">
    <label for="name">{{ __('Label') }}</label>
    <input type="text" name="name" id="name" class="form-control" maxlength="255"
           @if(! $isCreate) required @endif
           value="{{ old('name', $skill->name ?? '') }}"
           placeholder="{{ __('e.g. Newsletter skill') }}">
    <small class="form-text text-muted">{{ __('Shown in the AI mailing skill dropdown.') }}</small>
</div>

<div class="form-group">
    <label for="anthropic_skill_id">{{ __('Anthropic skill_id') }}</label>
    <input type="text" name="anthropic_skill_id" id="anthropic_skill_id" class="form-control" maxlength="128"
           @if(! $isCreate) required @endif
           value="{{ old('anthropic_skill_id', $skill->anthropic_skill_id ?? '') }}"
           placeholder="skill_01…">
    <small class="form-text text-muted">
        {{ __('MVP: paste the id from the Anthropic Skills console (custom skills look like skill_01…). Pre-built ids: pptx, xlsx, docx, pdf.') }}
    </small>
</div>

<div class="form-group">
    <label for="version">{{ __('Version') }}</label>
    <input type="text" name="version" id="version" class="form-control" maxlength="128" required
           value="{{ old('version', $skill->version ?? 'latest') }}"
           placeholder="latest">
    <small class="form-text text-muted">
        {{ __('Use “latest”, or pin a fixed version id (e.g. skver_01… / date-based for Anthropic skills).') }}
    </small>
</div>

@if ($isCreate)
    <div class="form-group">
        <label for="skill_zip">{{ __('Optional: upload Skill zip') }}</label>
        <input type="file" name="skill_zip" id="skill_zip" class="form-control-file" accept=".zip,application/zip">
        <small class="form-text text-muted">
            {{ __('Calls Anthropic POST /v1/skills (GA — no beta header required). Zip must include SKILL.md. If upload fails, leave this empty and paste skill_id above.') }}
            @if (config('services.anthropic.skills_beta'))
                {{ __('Beta header configured:') }} <code>{{ config('services.anthropic.skills_beta') }}</code>
            @endif
        </small>
        @error('skill_zip')
            <div class="text-danger small mt-1">{{ $message }}</div>
        @enderror
    </div>
@endif

<div class="form-group form-check">
    <input type="checkbox" name="is_default" id="is_default" class="form-check-input" value="1"
           @checked(old('is_default', $skill->is_default ?? false))>
    <label class="form-check-label" for="is_default">{{ __('Default skill for generate') }}</label>
</div>
