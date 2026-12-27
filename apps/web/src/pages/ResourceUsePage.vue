<template>
    <div class="flex flex-col gap-6">
        <PageHeader
            title="Resource use"
            title-id="page-title"
            description="Which parts of the app each person used, from which address and device. Loads include what the app fetches in the background. Only counts are kept, for 90 days, never what anyone wrote."
        />
        <ResourceUseList />
    </div>
</template>
