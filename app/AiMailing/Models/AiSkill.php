<?php

declare(strict_types=1);

namespace App\AiMailing\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Local registry of Anthropic Skills usable by the AI mailing generator.
 *
 * @property int $id
 * @property string $name
 * @property string $anthropic_skill_id
 * @property string $version
 * @property bool $is_default
 */
class AiSkill extends Model
{
    protected $table = 'ai_skills';

    protected $fillable = [
        'name',
        'anthropic_skill_id',
        'version',
        'is_default',
    ];

    protected function casts(): array
    {
        return [
            'is_default' => 'bool',
        ];
    }

    /**
     * Anthropic container skill type: pre-built short ids vs custom skill_… ids.
     */
    public function containerType(): string
    {
        $id = strtolower(trim($this->anthropic_skill_id));

        if (in_array($id, ['pptx', 'xlsx', 'docx', 'pdf'], true)) {
            return 'anthropic';
        }

        return 'custom';
    }

    /**
     * @return array{type: string, skill_id: string, version: string}
     */
    public function toContainerSkill(): array
    {
        $version = trim($this->version);

        if ($version === '') {
            $version = 'latest';
        }

        return [
            'type' => $this->containerType(),
            'skill_id' => trim($this->anthropic_skill_id),
            'version' => $version,
        ];
    }

    public static function markDefault(?self $skill): void
    {
        static::query()->where('is_default', true)->update(['is_default' => false]);

        if ($skill) {
            $skill->forceFill(['is_default' => true])->save();
        }
    }
}
