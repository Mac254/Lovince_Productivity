import type { HttpClient } from './client/createHttpClient';
import { accessEndpoints } from './endpoints/access';
import { accountingEndpoints } from './endpoints/accounting';
import { achievementEndpoints } from './endpoints/achievements';
import { bookEndpoints } from './endpoints/books';
import { roadmapEndpoints } from './endpoints/roadmap';
import { authEndpoints } from './endpoints/auth';
import { backupEndpoints } from './endpoints/backup';
import { blockerEndpoints } from './endpoints/blockers';
import { chatEndpoints } from './endpoints/chat';
import { checklistEndpoints } from './endpoints/checklist';
import { dashboardEndpoints } from './endpoints/dashboard';
import { liveEndpoints } from './endpoints/live';
import { dashboardV2Endpoints } from './endpoints/dashboardV2';
import { focusSessionEndpoints, focusTimerEndpoints } from './endpoints/focusSessions';
import { goalEndpoints } from './endpoints/goals';
import { goalV2Endpoints } from './endpoints/goalsV2';
import { journalEndpoints } from './endpoints/journal';
import { metricEndpoints } from './endpoints/metrics';
import { habitEndpoints } from './endpoints/habits';
import { timeEndpoints } from './endpoints/time';
import { trackedTimeEndpoints } from './endpoints/trackedTime';
import { profileEndpoints } from './endpoints/profile';
import { quoteEndpoints } from './endpoints/quotes';
import { reportEndpoints } from './endpoints/reports';
import { reviewEndpoints } from './endpoints/reviews';
import { searchEndpoints } from './endpoints/search';
import { settingsEndpoints } from './endpoints/settings';
import { wallpaperEndpoints } from './endpoints/wallpapers';
import { taskEndpoints } from './endpoints/tasks';
import { taskNoteEndpoints } from './endpoints/taskNotes';
import { taskTypeEndpoints } from './endpoints/taskTypes';
import { scheduleEndpoints } from './endpoints/schedules';
import { suggestionEndpoints } from './endpoints/suggestions';
import { timeBlockEndpoints } from './endpoints/timeBlocks';

export function createApi(http: HttpClient) {
    return {
        auth: authEndpoints(http),
        access: accessEndpoints(http),
        dashboard: dashboardEndpoints(http),
        tasks: taskEndpoints(http),
        goals: goalEndpoints(http),
        quotes: quoteEndpoints(http),
        blockers: blockerEndpoints(http),
        achievements: achievementEndpoints(http),
        books: bookEndpoints(http),
        roadmap: roadmapEndpoints(http),
        journal: journalEndpoints(http),
        reports: reportEndpoints(http),
        reviews: reviewEndpoints(http),
        metrics: metricEndpoints(http),
        time: timeEndpoints(http),
        trackedTime: trackedTimeEndpoints(http),
        habits: habitEndpoints(http),
        search: searchEndpoints(http),
        backup: backupEndpoints(http),
        profile: profileEndpoints(http),
        settings: settingsEndpoints(http),
        wallpapers: wallpaperEndpoints(http),
        focusSessions: focusSessionEndpoints(http),
        focusTimer: focusTimerEndpoints(http),
        taskTypes: taskTypeEndpoints(http),
        taskNotes: taskNoteEndpoints(http),
        chat: chatEndpoints(http),
        checklist: checklistEndpoints(http),
        timeBlocks: timeBlockEndpoints(http),
        schedules: scheduleEndpoints(http),
        suggestions: suggestionEndpoints(http),
        accounting: accountingEndpoints(http),
        v2: {
            dashboard: dashboardV2Endpoints(http),
            goals: goalV2Endpoints(http),
            live: liveEndpoints(http),
        },
    };
}

export type FocusApi = ReturnType<typeof createApi>;
