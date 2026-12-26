import { focusPage, viewTransition, type ViewDirection } from '@lovince/motion/view-transition';
import { prefersReducedMotion } from './motion';

export interface RoutePath {
    readonly path: string;
}

export function routeDirection(to: RoutePath, from: RoutePath): ViewDirection {
    if (to.path.startsWith(`${from.path.replace(/\/$/, '')}/`)) return 'forward';
    if (from.path.startsWith(`${to.path.replace(/\/$/, '')}/`)) return 'back';
    return 'none';
}

export function canTransitionRoutes(): boolean {
    return (
        typeof document !== 'undefined' && typeof document.startViewTransition === 'function' && !prefersReducedMotion()
    );
}

export { focusPage, viewTransition, type ViewDirection };
