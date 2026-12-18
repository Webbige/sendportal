<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin\AiSkills;

use App\AiMailing\Models\AiSkill;
use App\Http\Controllers\Controller;
use App\Services\AiMailing\AnthropicSkillUploader;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

class AiSkillController extends Controller
{
    public function index(): View
    {
        $skills = AiSkill::query()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return view('admin.ai-skills.index', compact('skills'));
    }

    public function create(): View
    {
        return view('admin.ai-skills.create');
    }

    public function store(Request $request, AnthropicSkillUploader $uploader): RedirectResponse
    {
        $uploading = $request->hasFile('skill_zip');
        $data = $this->validated($request, uploading: $uploading);

        if ($uploading) {
            try {
                $uploaded = $uploader->uploadZip(
                    $request->file('skill_zip'),
                    $data['name'] !== '' ? $data['name'] : null
                );
            } catch (RuntimeException $e) {
                return back()
                    ->withInput()
                    ->withErrors(['skill_zip' => $e->getMessage()]);
            } catch (Throwable $e) {
                report($e);

                return back()
                    ->withInput()
                    ->withErrors([
                        'skill_zip' => __('Skill upload failed unexpectedly. Paste a skill_id instead.'),
                    ]);
            }

            $data['anthropic_skill_id'] = $uploaded['skill_id'];

            if ($data['name'] === '' && ! empty($uploaded['display_name'])) {
                $data['name'] = $uploaded['display_name'];
            }
        }

        if ($data['name'] === '' || $data['anthropic_skill_id'] === '') {
            $errors = [];
            if ($data['name'] === '') {
                $errors['name'] = __('A label is required.');
            }
            if ($data['anthropic_skill_id'] === '') {
                $errors['anthropic_skill_id'] = __('Paste a skill_id, or upload a Skill zip.');
            }

            return back()->withInput()->withErrors($errors);
        }

        if (AiSkill::query()->where('anthropic_skill_id', $data['anthropic_skill_id'])->exists()) {
            return back()
                ->withInput()
                ->withErrors([
                    'anthropic_skill_id' => __('This Anthropic skill_id is already registered.'),
                ]);
        }

        $skill = AiSkill::query()->create([
            'name' => $data['name'],
            'anthropic_skill_id' => $data['anthropic_skill_id'],
            'version' => $data['version'],
            'is_default' => false,
        ]);

        if ($data['is_default']) {
            AiSkill::markDefault($skill);
        }

        return redirect()
            ->route('admin.ai-skills.index')
            ->with('success', __('AI skill saved.'));
    }

    public function edit(AiSkill $aiSkill): View
    {
        return view('admin.ai-skills.edit', ['skill' => $aiSkill]);
    }

    public function update(Request $request, AiSkill $aiSkill): RedirectResponse
    {
        $data = $this->validated($request, skill: $aiSkill);

        $aiSkill->update([
            'name' => $data['name'],
            'anthropic_skill_id' => $data['anthropic_skill_id'],
            'version' => $data['version'],
        ]);

        if (! empty($data['is_default'])) {
            AiSkill::markDefault($aiSkill->fresh());
        } elseif ($aiSkill->is_default) {
            $aiSkill->forceFill(['is_default' => false])->save();
        }

        return redirect()
            ->route('admin.ai-skills.index')
            ->with('success', __('AI skill updated.'));
    }

    public function destroy(AiSkill $aiSkill): RedirectResponse
    {
        $aiSkill->delete();

        return redirect()
            ->route('admin.ai-skills.index')
            ->with('success', __('AI skill deleted.'));
    }

    /**
     * @return array{name: string, anthropic_skill_id: string, version: string, is_default: bool}
     */
    private function validated(Request $request, ?AiSkill $skill = null, bool $uploading = false): array
    {
        $rules = [
            'name' => [$uploading ? 'nullable' : 'required', 'string', 'max:255'],
            'version' => ['required', 'string', 'max:128'],
            'is_default' => ['sometimes', 'boolean'],
            'skill_zip' => ['nullable', 'file', 'mimes:zip', 'max:10240'],
        ];

        if ($uploading) {
            $rules['skill_zip'] = ['required', 'file', 'mimes:zip', 'max:10240'];
            $rules['anthropic_skill_id'] = ['nullable', 'string', 'max:128'];
        } else {
            $rules['anthropic_skill_id'] = [
                'required',
                'string',
                'max:128',
                Rule::unique('ai_skills', 'anthropic_skill_id')->ignore($skill?->id),
            ];
        }

        $data = $request->validate($rules);

        $version = trim((string) ($data['version'] ?? 'latest'));
        if ($version === '' || strtolower($version) === 'latest') {
            $version = 'latest';
        }

        return [
            'name' => trim((string) ($data['name'] ?? '')),
            'anthropic_skill_id' => trim((string) ($data['anthropic_skill_id'] ?? '')),
            'version' => $version,
            'is_default' => $request->boolean('is_default'),
        ];
    }
}
