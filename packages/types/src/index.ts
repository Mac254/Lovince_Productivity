export * from './generated/contract';

export type { AuthSession, Me, Notes, User } from './models/user';
export { ACCOUNT_STATUSES, ACTIVITY_TYPES, REGISTRATION_MODES } from './models/access';
export type {
    Access,
    AccessEvent,
    AccessEventDetail,
    AccountStatus,
    ActivityFilters,
    ActivityType,
    ManagedUser,
    ManagedUserInput,
    ManagedUserPage,
    PermissionGroup,
    RegistrationMode,
    ResourceUse,
    Role,
    RoleInput,
    RoleRef,
    UserFilters,
    UserProfile,
    UserSession,
    UserWithPassword,
} from './models/access';
export type { GoalRef, IsoDate, IsoDateTime, Task, TaskCover } from './models/task';
export type { Goal, GoalListItem, GoalProgress } from './models/goal';
export type { Quote } from './models/quote';
export type { Blocker } from './models/blocker';
export type { Achievement } from './models/achievement';
export type { Book, BookReading, BookTask } from './models/book';
export type { RoadmapItem, RoadmapItemInput, RoadmapMilestone, RoadmapMoneyGoal } from './models/roadmap';
export type { JournalContext, JournalEntry } from './models/journal';
export type {
    FocusDay,
    FocusHistory,
    FocusSession,
    FocusSessionInput,
    FocusTimerState,
    FocusTimerSync,
} from './models/focusSession';
export type { Wallpaper } from './models/wallpaper';
export type { TimeBlock, TimeBlockInput } from './models/timeBlock';
export type { Schedule, ScheduleInput, ScheduleItem } from './models/schedule';
export type { Suggestion, SuggestionAction, SuggestionInput } from './models/suggestion';
export type { TaskType, TaskTypeRef } from './models/taskType';
export type { TaskNote } from './models/taskNote';
export type { ChecklistItem, ChecklistItemInput } from './models/checklist';
export type { SettingDescription, SettingsChanges, SettingsModuleDescription, SettingsState } from './models/settings';

export type {
    AccountingCategory,
    Budget,
    FinancialAccount,
    FinancialAccountRef,
    FinancialGoal,
    GoalContribution,
    MinorUnits,
    MoneyRule,
    MoneyRuleSuggestion,
    RecurringTransaction,
    Transaction,
} from './models/accounting';

export type { Paginated, PaginationMeta, Resource, ValidationErrors } from './api/envelope';
export type {
    AchievementInput,
    BookInput,
    BookReadingInput,
    BookTaskInput,
    BlockerInput,
    GoalInput,
    LoginInput,
    PasswordInput,
    RegisterInput,
    TaskInput,
    TaskUpdateInput,
    TaskNoteInput,
    TaskTypeInput,
} from './api/inputs';
export type { AchievementFilters, BlockerFilters, BookFilters, GoalFilters, TaskFilters } from './api/filters';
export type {
    Dashboard,
    DashboardLayout,
    DashboardLayoutItem,
    DashboardStats,
    DashboardTile,
    DashboardWidgetName,
    DashboardWidgets,
    FocusToday,
    IntegrationSummary,
} from './api/dashboard';
export type { LiveArea, LiveConfig, RecordsChangedEvent } from './api/live';
export type {
    DailyReport,
    DailyReportSummary,
    ReportAchievement,
    ReportBlocker,
    ReportReading,
    ReportGoal,
    ReportSuggestion,
    ReportSummary,
    ReportTask,
    ReportWorkLogEntry,
    TypeBreakdownRow,
} from './api/reports';
export type {
    AchievementMetrics,
    ActivityStreak,
    FocusMetrics,
    MetricInsight,
    MetricRange,
    ListeningMetrics,
    HabitMetrics,
    Metrics,
    ReadingMetrics,
    SuggestionMetrics,
} from './api/metrics';
export type { SearchKind, SearchResult } from './api/search';
export type { BackupImportResult } from './api/backup';
export type {
    Reflection,
    Review,
    ReviewBucket,
    ReviewGoal,
    ReviewInput,
    ReviewPrompt,
    ReviewSummary,
    ShorterReview,
} from './api/reviews';
export type {
    AccountInput,
    AccountingDashboard,
    AccountingInsight,
    AccountingPeriod,
    BudgetInput,
    BudgetMonth,
    BudgetSummary,
    CashFlow,
    CashFlowAccount,
    CategoryAmount,
    CategoryInput,
    FinancialGoalInput,
    GoalContributionInput,
    GoalSummary,
    IncomeStatement,
    MoneyRuleInput,
    MonthTotals,
    MoneyTrend,
    RecurringTransactionInput,
    TransactionFilters,
    TransactionInput,
} from './api/accounting';
export type { Habit, HabitDay, HabitDayStatus, HabitSummary, HabitWindow } from './api/habits';
export type { TimeActivity, TimeBucket, TimeCategory, TimeRange, TimeSummary } from './api/time';
export type { ChatItem, ChatItemKind, ChatItemState, ChatMessage, ChatMessageInput } from './api/chat';
export type { TrackedItem, TrackedKind, TrackedTime } from './api/trackedTime';
