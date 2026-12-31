import type { GoalTone } from '@focus/types';

/** Static class names so Tailwind can see them; tone colours are identity, never status. */
export const toneDot: Record<GoalTone, string> = {
    green: 'bg-tone-green',
    blue: 'bg-tone-blue',
    amber: 'bg-tone-amber',
    violet: 'bg-tone-violet',
    rose: 'bg-tone-rose',
    cyan: 'bg-tone-cyan',
};

export const toneBorder: Record<GoalTone, string> = {
    green: 'border-tone-green',
    blue: 'border-tone-blue',
    amber: 'border-tone-amber',
    violet: 'border-tone-violet',
    rose: 'border-tone-rose',
    cyan: 'border-tone-cyan',
};

export const toneSubtle: Record<GoalTone, string> = {
    green: 'bg-tone-green-subtle',
    blue: 'bg-tone-blue-subtle',
    amber: 'bg-tone-amber-subtle',
    violet: 'bg-tone-violet-subtle',
    rose: 'bg-tone-rose-subtle',
    cyan: 'bg-tone-cyan-subtle',
};

export const toneText: Record<GoalTone, string> = {
    green: 'text-tone-green',
    blue: 'text-tone-blue',
    amber: 'text-tone-amber',
    violet: 'text-tone-violet',
    rose: 'text-tone-rose',
    cyan: 'text-tone-cyan',
};
