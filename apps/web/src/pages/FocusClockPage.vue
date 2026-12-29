<script setup lang="ts">
import { LIMITS } from '@focus/types';
import { useWallpapers } from '@/features/clock/useWallpapers';
import { customWallpaperKey, timerFaces, useClockPrefs, wallpapers } from '@/features/clock/wallpapers';
import { isoWeek } from '@/lib/dates';
import { createTicker } from '@/lib/ticker';

const router = useRouter();
const route = useRoute();
const dashboard = useDashboard();
const preferences = usePreferencesStore();

const modes = [
    { id: 'clock', label: 'Clock' },
    { id: 'timer', label: 'Timer' },
] as const;
const zen = computed<boolean>({
    get: () => route.query.zen === '1',
    set: (value) => void router.replace({ query: value ? { zen: '1' } : {} }),
});
const mode = computed<'clock' | 'timer'>({
    get: () => (route.query.mode === 'timer' && !zen.value ? 'timer' : 'clock'),
    set: (value) => void router.replace({ query: value === 'timer' ? { mode: 'timer' } : {} }),
});

const prefs = useClockPrefs();
const { uploads, uploading, activeUpload, wallpaper, load: loadUploads, upload, removeActive } = useWallpapers(prefs);
const ticker = createTicker();

const now = ref(new Date());
const controlsVisible = ref(true);
const settingsOpen = ref(false);
const historyOpen = ref(false);
const fullscreen = ref(false);
const root = ref<HTMLElement | null>(null);
const settings = ref<HTMLElement | null>(null);
let tick: number | undefined;
let idle: number | undefined;

const photoStyle = computed(() =>
    activeUpload.value
        ? { backgroundImage: `linear-gradient(rgb(0 0 0 / 0.35), rgb(0 0 0 / 0.6)), url("${activeUpload.value.url}")` }
        : undefined,
);

const timeParts = computed(() =>
    new Intl.DateTimeFormat(undefined, {
        hour: prefs.hour12 ? 'numeric' : '2-digit',
        minute: '2-digit',
        hour12: prefs.hour12,
    }).formatToParts(now.value),
);
const time = computed(() =>
    timeParts.value
        .filter((part) => part.type !== 'dayPeriod')
        .map((part) => part.value)
        .join('')
        .trim(),
);
const period = computed(() => timeParts.value.find((part) => part.type === 'dayPeriod')?.value ?? '');
const seconds = computed(() => now.value.getSeconds());
const dateLine = computed(
    () =>
        `${new Intl.DateTimeFormat(undefined, { weekday: 'long', day: 'numeric', month: 'long' }).format(now.value)} · Week ${isoWeek(now.value)}`,
);
const showControls = computed(
    () => controlsVisible.value || settingsOpen.value || historyOpen.value || mode.value === 'timer',
);

function wake(): void {
    controlsVisible.value = true;
    window.clearTimeout(idle);
    idle = window.setTimeout(() => (controlsVisible.value = false), 3000);
}

async function toggleFullscreen(): Promise<void> {
    try {
        if (document.fullscreenElement) await document.exitFullscreen();
        else await root.value?.requestFullscreen();
    } catch {
        // refused in some frames; the page still fills the window
    }
}

function onKey(event: KeyboardEvent): void {
    wake();
    if (event.key === 'Escape') {
        settingsOpen.value = false;
        if (zen.value && !historyOpen.value) zen.value = false;
    }
    if (historyOpen.value) return;
    const target = event.target as HTMLElement | null;
    if (
        target &&
        (['INPUT', 'TEXTAREA'].includes(target.tagName) || target.closest('[role="combobox"], [role="listbox"]'))
    )
        return;
    if (event.ctrlKey || event.metaKey || event.altKey) return;
    if (event.key.toLowerCase() === 'f') void toggleFullscreen();
    if (event.key.toLowerCase() === 'z') zen.value = !zen.value;
}

function onPointerDown(event: PointerEvent): void {
    if (settingsOpen.value && !settings.value?.contains(event.target as Node)) settingsOpen.value = false;
}

function openHistory(): void {
    settingsOpen.value = false;
    historyOpen.value = true;
}

function onFile(file: File): void {
    void upload(file);
}

const syncFullscreen = () => (fullscreen.value = !!document.fullscreenElement);

watch(
    () => prefs.tick,
    (on) => (on ? ticker.start() : ticker.stop()),
);

onMounted(() => {
    tick = window.setInterval(() => (now.value = new Date()), 250);
    document.addEventListener('fullscreenchange', syncFullscreen);
    document.addEventListener('keydown', onKey);
    document.addEventListener('pointerdown', onPointerDown);
    if (prefs.tick) ticker.start();
    void loadUploads();
    wake();
});

onBeforeUnmount(() => {
    window.clearInterval(tick);
    window.clearTimeout(idle);
    ticker.stop();
    document.removeEventListener('fullscreenchange', syncFullscreen);
    document.removeEventListener('keydown', onKey);
    document.removeEventListener('pointerdown', onPointerDown);
    if (document.fullscreenElement) void document.exitFullscreen();
});
</script>

<template>
    <main
        ref="root"
        :class="[
            'clock relative flex min-h-dvh flex-col overflow-x-hidden bg-chrome',
            wallpaper.ink === 'light' ? 'text-chrome-fg' : 'text-fg-inverse',
            activeUpload && 'on-photo',
            !showControls && 'cursor-none',
        ]"
        @pointermove="wake"
        @focusin="wake"
    >
        <Transition name="wallpaper">
            <div
                :key="activeUpload ? `photo-${activeUpload.id}` : wallpaper.id"
                :class="['wallpaper-layer', `wallpaper-${wallpaper.id}`]"
                :style="photoStyle"
                aria-hidden="true"
            />
        </Transition>

        <h1 class="sr-only">{{ mode === 'timer' ? 'Focus timer' : 'Focus clock' }}</h1>

        <header
            :class="[
                'z-(--z-sticky) flex flex-wrap items-center justify-between gap-3 p-4 transition-opacity duration-(--duration-slow) sm:p-6',
                showControls ? 'opacity-100' : 'pointer-events-none opacity-0',
            ]"
        >
            <div class="flex items-center gap-3">
                <IconButton
                    icon="arrow-left"
                    label="Leave focus mode"
                    variant="secondary"
                    motion="nudge-back"
                    :to="{ name: 'dashboard' }"
                />
                <div v-if="!zen" role="group" aria-label="Mode" class="flex rounded-full bg-chrome p-1 shadow-floating">
                    <Pressable
                        v-for="item in modes"
                        :key="item.id"
                        type="button"
                        :aria-pressed="mode === item.id"
                        :class="[
                            'h-(--control-sm) rounded-full px-4 text-label font-semibold transition-colors',
                            mode === item.id
                                ? 'bg-highlight text-highlight-ink'
                                : 'text-chrome-fg hover:bg-chrome-hover',
                        ]"
                        @click="mode = item.id"
                    >
                        {{ item.label }}
                    </Pressable>
                </div>
            </div>

            <div
                ref="settings"
                class="relative ml-auto flex items-center gap-1 rounded-full bg-chrome p-1 shadow-floating"
            >
                <Pressable
                    type="button"
                    :aria-pressed="zen"
                    :class="[
                        'flex h-(--control-sm) items-center gap-2 rounded-full px-3 text-label font-semibold transition-colors sm:px-4',
                        zen ? 'bg-highlight text-highlight-ink' : 'text-chrome-fg hover:bg-chrome-hover',
                    ]"
                    @click="zen = !zen"
                >
                    <Icon name="monitor" size="sm" />
                    <span class="sr-only sm:not-sr-only">{{ zen ? 'Leave zen (Z)' : 'Zen (Z)' }}</span>
                </Pressable>
                <Pressable
                    v-if="!zen"
                    type="button"
                    :aria-expanded="historyOpen"
                    aria-haspopup="dialog"
                    :class="[
                        'flex h-(--control-sm) items-center gap-2 rounded-full px-3 text-label font-semibold text-chrome-fg transition-colors hover:bg-chrome-hover sm:px-4',
                        historyOpen && 'bg-chrome-hover',
                    ]"
                    @click="openHistory"
                >
                    <Icon name="history" size="sm" />
                    <span class="sr-only sm:not-sr-only">History</span>
                </Pressable>
                <Pressable
                    v-if="!zen"
                    type="button"
                    :aria-expanded="settingsOpen"
                    aria-controls="clock-settings"
                    :class="[
                        'h-(--control-sm) rounded-full px-4 text-label font-semibold text-chrome-fg transition-colors hover:bg-chrome-hover',
                        settingsOpen && 'bg-chrome-hover',
                    ]"
                    @click="settingsOpen = !settingsOpen"
                >
                    Display
                </Pressable>
                <IconButton
                    :icon="fullscreen ? 'exit-fullscreen' : 'fullscreen'"
                    :label="fullscreen ? 'Exit full screen (F)' : 'Full screen (F)'"
                    variant="primary"
                    size="sm"
                    @click="toggleFullscreen"
                />

                <Transition name="panel">
                    <div
                        v-show="settingsOpen"
                        id="clock-settings"
                        role="group"
                        aria-label="Display settings"
                        class="absolute top-full right-0 mt-2 flex settings-panel flex-col gap-6 rounded-lg border border-chrome-border bg-chrome p-6 text-chrome-fg shadow-overlay"
                    >
                        <div class="flex flex-col gap-3">
                            <p class="text-caption font-semibold tracking-wide text-chrome-fg-muted uppercase">
                                Wallpaper
                            </p>
                            <div class="grid grid-cols-6 gap-2">
                                <Pressable
                                    v-for="item in wallpapers"
                                    :key="item.id"
                                    type="button"
                                    :aria-label="`Wallpaper: ${item.label}`"
                                    :aria-pressed="prefs.wallpaper === item.id"
                                    :title="item.label"
                                    :class="[
                                        'swatch aspect-square rounded-md border-2 transition-transform duration-(--duration-fast) hover:scale-105',
                                        `wallpaper-${item.id}`,
                                        prefs.wallpaper === item.id ? 'border-highlight' : 'border-chrome-border',
                                    ]"
                                    @click="prefs.wallpaper = item.id"
                                />
                                <Pressable
                                    v-for="item in uploads"
                                    :key="`custom-${item.id}`"
                                    type="button"
                                    :aria-label="`Wallpaper: ${item.name}`"
                                    :aria-pressed="prefs.wallpaper === customWallpaperKey(item.id)"
                                    :title="item.name"
                                    :class="[
                                        'swatch aspect-square rounded-md border-2 bg-chrome-hover transition-transform duration-(--duration-fast) hover:scale-105',
                                        prefs.wallpaper === customWallpaperKey(item.id)
                                            ? 'border-highlight'
                                            : 'border-chrome-border',
                                    ]"
                                    :style="{ backgroundImage: `url(&quot;${item.url}&quot;)` }"
                                    @click="prefs.wallpaper = customWallpaperKey(item.id)"
                                />
                                <FilePicker
                                    v-if="uploads.length < LIMITS.wallpapers"
                                    v-slot="{ open }"
                                    accept="image/jpeg,image/png,image/webp"
                                    label="Choose a wallpaper image"
                                    :disabled="uploading"
                                    @pick="onFile"
                                >
                                    <IconButton
                                        icon="upload"
                                        label="Add your own wallpaper"
                                        variant="ghost"
                                        size="sm"
                                        class="aspect-square size-auto rounded-md border-2 border-dashed border-chrome-border text-chrome-fg hover:bg-chrome-hover"
                                        :disabled="uploading"
                                        @click="open"
                                    />
                                </FilePicker>
                            </div>
                            <Pressable
                                v-if="activeUpload"
                                type="button"
                                class="self-start text-label font-semibold text-chrome-fg-muted underline-offset-4 hover:text-chrome-fg hover:underline"
                                @click="removeActive"
                            >
                                Remove this photo
                            </Pressable>
                        </div>

                        <div v-if="mode === 'timer'" class="flex flex-col gap-3">
                            <p
                                id="timer-face-label"
                                class="text-caption font-semibold tracking-wide text-chrome-fg-muted uppercase"
                            >
                                Timer face
                            </p>
                            <div
                                role="group"
                                aria-labelledby="timer-face-label"
                                class="grid grid-cols-2 gap-2 rounded-lg bg-chrome-hover p-1"
                            >
                                <Pressable
                                    v-for="item in timerFaces"
                                    :key="item.id"
                                    type="button"
                                    :aria-pressed="prefs.face === item.id"
                                    :class="[
                                        'h-(--control-sm) rounded-md text-label font-semibold transition-colors',
                                        prefs.face === item.id
                                            ? 'bg-highlight text-highlight-ink'
                                            : 'text-chrome-fg hover:bg-chrome',
                                    ]"
                                    @click="prefs.face = item.id"
                                >
                                    {{ item.label }}
                                </Pressable>
                            </div>
                        </div>

                        <div class="flex flex-col gap-3">
                            <p class="text-caption font-semibold tracking-wide text-chrome-fg-muted uppercase">Time</p>
                            <div
                                role="group"
                                aria-label="Time format"
                                class="grid grid-cols-2 rounded-full bg-chrome-hover p-1"
                            >
                                <Pressable
                                    v-for="option in [false, true]"
                                    :key="String(option)"
                                    type="button"
                                    :aria-pressed="prefs.hour12 === option"
                                    :class="[
                                        'h-(--control-sm) rounded-full text-label font-semibold transition-colors',
                                        prefs.hour12 === option ? 'bg-highlight text-highlight-ink' : 'text-chrome-fg',
                                    ]"
                                    @click="prefs.hour12 = option"
                                >
                                    {{ option ? '12-hour' : '24-hour' }}
                                </Pressable>
                            </div>
                            <Pressable
                                v-for="toggle in [
                                    { key: 'seconds', label: 'Show seconds' },
                                    { key: 'tick', label: 'Ticking sound' },
                                ] as const"
                                :key="toggle.key"
                                type="button"
                                role="switch"
                                :aria-checked="prefs[toggle.key]"
                                class="flex items-center justify-between gap-3 text-label font-semibold"
                                @click="prefs[toggle.key] = !prefs[toggle.key]"
                            >
                                {{ toggle.label }}
                                <span
                                    :class="[
                                        'switch relative h-5 w-9 rounded-full transition-colors',
                                        prefs[toggle.key] ? 'bg-highlight' : 'bg-chrome-border',
                                    ]"
                                    aria-hidden="true"
                                />
                            </Pressable>
                        </div>

                        <p class="text-caption text-chrome-fg-muted">
                            Press <kbd class="font-semibold text-chrome-fg">F</kbd> for full screen and
                            <kbd class="font-semibold text-chrome-fg">Z</kbd> for zen
                        </p>
                    </div>
                </Transition>
            </div>
        </header>

        <Transition name="mode" mode="out-in">
            <div v-if="mode === 'timer'" key="timer" class="flex flex-1 justify-center px-4 pb-12">
                <FocusTimer :face="prefs.face" />
            </div>

            <div v-else key="clock" class="flex flex-1 flex-col px-4 pb-6 sm:px-12 sm:pb-8">
                <div class="flex flex-1 flex-col items-center justify-center py-8">
                    <div class="flex w-full flex-col items-stretch gap-12 sm:w-auto">
                        <div class="flex flex-col items-center gap-4 text-center">
                            <p class="text-label font-semibold tracking-wide uppercase opacity-70">{{ dateLine }}</p>
                            <time
                                :datetime="now.toISOString()"
                                :class="['clock-face font-display font-semibold tabular', zen && 'is-zen']"
                            >
                                <RollingDigits :text="time" />
                                <span v-if="period || prefs.seconds" class="clock-aside">
                                    <span v-if="period">{{ period }}</span>
                                    <RollingDigits
                                        v-if="prefs.seconds"
                                        :text="String(seconds).padStart(2, '0')"
                                        :label="`${seconds} seconds`"
                                        class="opacity-60"
                                    />
                                </span>
                            </time>
                            <div
                                v-if="prefs.seconds"
                                class="sweep h-0.5 w-full overflow-hidden rounded-full"
                                aria-hidden="true"
                            >
                                <div
                                    :class="['sweep-fill h-full', seconds === 0 && 'is-reset']"
                                    :style="{ transform: `scaleX(${seconds / 59})` }"
                                />
                            </div>
                        </div>

                        <TodayStrip
                            v-if="!zen"
                            :data="dashboard.data"
                            :error="dashboard.error"
                            @retry="dashboard.load()"
                        />
                    </div>
                </div>

                <footer v-if="!zen" class="flex flex-col gap-6">
                    <figure v-if="preferences.prefs.showQuotes && dashboard.data?.quote" class="max-w-dialog">
                        <blockquote class="text-body font-medium text-balance opacity-80">
                            “{{ dashboard.data.quote.text }}”
                        </blockquote>
                        <figcaption class="mt-1 text-caption opacity-60">
                            {{ dashboard.data.quote.author ?? 'Unknown' }}
                        </figcaption>
                    </figure>
                    <DayRail :now="now" :hour12="prefs.hour12" />
                </footer>
            </div>
        </Transition>

        <FocusHistory v-model:open="historyOpen" />
    </main>
</template>

<style scoped>
.clock {
    isolation: isolate;
}

.wallpaper-layer {
    position: absolute;
    inset: 0;
    z-index: -1;
}

.wallpaper-enter-active,
.wallpaper-leave-active {
    transition: opacity var(--duration-slower) var(--ease-in-out);
}

.wallpaper-enter-from,
.wallpaper-leave-to {
    opacity: 0;
}

.mode-enter-active {
    transition:
        opacity var(--duration-slow) var(--ease-out),
        transform var(--duration-slow) var(--ease-out);
}

.mode-leave-active {
    transition:
        opacity var(--duration-fast) var(--ease-in),
        transform var(--duration-fast) var(--ease-in);
}

.mode-enter-from {
    opacity: 0;
    transform: translateY(8px);
}

.mode-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}

.clock-face {
    display: inline-flex;
    align-items: flex-end;
    gap: 0.06em;
    animation: clock-in var(--duration-slower) var(--ease-out) both;
    font-size: clamp(5rem, 19vw, 17rem);
    letter-spacing: var(--tracking-tight);
    line-height: 0.9;
}

@keyframes clock-in {
    from {
        opacity: 0;
        transform: scale(0.97);
    }
}

.clock-face.is-zen {
    font-size: clamp(6rem, 27vw, 30rem);
}

.clock-aside {
    display: inline-flex;
    flex-direction: column;
    align-items: flex-start;
    padding-bottom: 0.08em;
    font-size: 0.22em;
    line-height: 1.1;
    letter-spacing: var(--tracking-normal);
}

.sweep {
    background: color-mix(in oklab, currentColor 14%, transparent);
}

.sweep-fill {
    background: var(--highlight);
    transform-origin: left;
    transition: transform 1s linear;
}

.sweep-fill.is-reset {
    transition: none;
}

.settings-panel {
    width: min(20rem, calc(100vw - 2rem));
}

.switch::after {
    content: '';
    position: absolute;
    top: 2px;
    left: 2px;
    width: calc(1.25rem - 4px);
    height: calc(1.25rem - 4px);
    border-radius: var(--radius-full);
    background: var(--chrome-fg);
    transition: transform var(--duration-fast) var(--ease-out);
}

[aria-checked='true'] .switch::after {
    background: var(--highlight-ink);
    transform: translateX(1rem);
}

.panel-enter-active,
.panel-leave-active {
    transition:
        opacity var(--duration-fast) var(--ease-out),
        transform var(--duration-fast) var(--ease-out);
}

.panel-enter-from,
.panel-leave-to {
    opacity: 0;
    transform: translateY(-4px);
}

.wallpaper-neon {
    background:
        radial-gradient(60% 50% at 20% 25%, color-mix(in oklab, var(--highlight) 45%, transparent), transparent 70%),
        radial-gradient(50% 45% at 85% 80%, color-mix(in oklab, var(--highlight) 30%, transparent), transparent 70%),
        var(--chrome);
}

.wallpaper-grid {
    background:
        linear-gradient(color-mix(in oklab, var(--chrome-fg) 7%, transparent) 1px, transparent 1px) 0 0 / 48px 48px,
        linear-gradient(90deg, color-mix(in oklab, var(--chrome-fg) 7%, transparent) 1px, transparent 1px) 0 0 / 48px
            48px,
        var(--chrome-hover);
}

.wallpaper-aurora {
    background:
        radial-gradient(120% 70% at 50% 120%, color-mix(in oklab, var(--highlight) 55%, transparent), transparent 60%),
        linear-gradient(160deg, var(--chrome), var(--chrome-hover) 60%, var(--chrome));
}

.wallpaper-tones {
    background:
        radial-gradient(40% 40% at 15% 20%, color-mix(in oklab, var(--tone-violet) 55%, transparent), transparent 70%),
        radial-gradient(40% 40% at 85% 25%, color-mix(in oklab, var(--tone-blue) 55%, transparent), transparent 70%),
        radial-gradient(45% 45% at 70% 85%, color-mix(in oklab, var(--tone-green) 55%, transparent), transparent 70%),
        radial-gradient(35% 35% at 20% 85%, color-mix(in oklab, var(--tone-rose) 45%, transparent), transparent 70%),
        var(--chrome);
}

.wallpaper-midnight {
    background: var(--chrome);
}

.wallpaper-paper {
    background:
        radial-gradient(80% 60% at 50% 0%, var(--surface-inverse-hover), transparent 70%), var(--surface-inverse);
}

.wallpaper-dusk {
    background:
        radial-gradient(90% 60% at 50% 110%, color-mix(in oklab, var(--tone-rose) 60%, transparent), transparent 65%),
        radial-gradient(70% 50% at 80% 10%, color-mix(in oklab, var(--tone-violet) 45%, transparent), transparent 70%),
        linear-gradient(180deg, var(--chrome), var(--chrome-hover));
}

.wallpaper-forest {
    background:
        radial-gradient(70% 55% at 25% 100%, color-mix(in oklab, var(--tone-green) 55%, transparent), transparent 70%),
        radial-gradient(50% 40% at 85% 15%, color-mix(in oklab, var(--tone-green) 25%, transparent), transparent 70%),
        linear-gradient(200deg, var(--chrome-hover), var(--chrome) 70%);
}

.wallpaper-ocean {
    background:
        radial-gradient(80% 60% at 0% 0%, color-mix(in oklab, var(--tone-cyan) 45%, transparent), transparent 70%),
        radial-gradient(90% 70% at 100% 100%, color-mix(in oklab, var(--tone-blue) 55%, transparent), transparent 70%),
        var(--chrome);
}

.wallpaper-ember {
    background:
        radial-gradient(60% 45% at 50% 100%, color-mix(in oklab, var(--tone-amber) 60%, transparent), transparent 70%),
        radial-gradient(45% 35% at 50% 100%, color-mix(in oklab, var(--tone-rose) 50%, transparent), transparent 70%),
        var(--chrome);
}

.wallpaper-dots {
    background:
        radial-gradient(color-mix(in oklab, var(--chrome-fg) 16%, transparent) 1px, transparent 1.5px) 0 0 / 24px 24px,
        radial-gradient(70% 60% at 50% 40%, color-mix(in oklab, var(--highlight) 14%, transparent), transparent 70%),
        var(--chrome);
}

.wallpaper-dawn {
    background:
        radial-gradient(90% 60% at 50% 110%, color-mix(in oklab, var(--tone-amber) 40%, transparent), transparent 70%),
        radial-gradient(60% 50% at 15% 0%, color-mix(in oklab, var(--tone-rose) 25%, transparent), transparent 70%),
        var(--surface-inverse);
}

.wallpaper-photo {
    background-color: var(--chrome);
    background-size: cover;
    background-position: center;
}

.on-photo .clock-face,
.on-photo :deep(.timer-digits) {
    text-shadow: 0 2px 24px rgb(0 0 0 / 0.55);
}

.swatch {
    background-size: cover;
}
</style>
