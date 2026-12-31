/**
 * Component tokens: decisions specific to one component family.
 * Values reference semantic roles or scale primitives, never ramps.
 */
export const componentTokens = {
    'control-sm': '2.25rem',
    'control-md': '2.75rem',
    'control-lg': '3.5rem',
    'icon-sm': '1rem',
    'icon-md': '1.25rem',
    'icon-lg': '1.5rem',
    'notch-radius': '1.25rem',
    'notch-corner': '1.75rem',
    'sidebar-width': '17rem',
    'sidebar-collapsed-width': '4.5rem',
    'topbar-height': '4.5rem',
    'dialog-width': 'calc(100% - 2rem)',
    'dialog-max-height': 'calc(100dvh - 2rem)',
    'dialog-tall-height': 'min(44rem, calc(100dvh - 2rem))',
    'safe-bottom': 'env(safe-area-inset-bottom, 0px)',
    'ring-size': '3.5rem',
    'kanban-column': '15rem',
    'conversation-height': 'calc(100dvh - 14rem)',
    'floating-panel-width': 'min(28rem, calc(100vw - 2rem))',
    'floating-panel-max-height': 'calc(100dvh - 15rem)',
} as const;
