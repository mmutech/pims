<dialog
    id="app-confirm-dialog"
    aria-labelledby="app-confirm-heading"
    aria-describedby="app-confirm-message"
    class="app-confirm-dialog w-[calc(100%-2rem)] max-w-md rounded-2xl border border-zinc-200/80 bg-white p-0 text-zinc-800 shadow-2xl dark:border-white/10 dark:bg-zinc-900 dark:text-zinc-200"
>
    <div class="p-6">
        <div class="flex items-start gap-4">
            <span data-confirm-icon class="grid size-10 shrink-0 place-items-center rounded-full bg-amber-50 text-amber-600 ring-1 ring-amber-100 dark:bg-amber-400/10 dark:text-amber-300 dark:ring-amber-300/20">
                <flux:icon name="exclamation-triangle" variant="outline" class="size-5" />
            </span>

            <div class="min-w-0 flex-1">
                <h2 id="app-confirm-heading" data-confirm-heading class="text-base font-semibold tracking-tight text-zinc-900 dark:text-white">
                    Confirm action
                </h2>
                <p id="app-confirm-message" data-confirm-message class="mt-1.5 text-sm leading-relaxed text-zinc-600 dark:text-zinc-300"></p>
            </div>
        </div>

        <div class="mt-6 flex flex-wrap justify-end gap-2">
            <button
                type="button"
                data-confirm-cancel
                class="inline-flex h-9 items-center justify-center rounded-lg border border-zinc-200 bg-white px-3.5 text-sm font-medium text-zinc-700 shadow-xs transition hover:bg-zinc-50 focus:outline-none focus-visible:ring-2 focus-visible:ring-navy-500 dark:border-zinc-600 dark:bg-zinc-700 dark:text-white dark:hover:bg-zinc-600"
            >
                Cancel
            </button>

            <button
                type="button"
                data-confirm-accept
                class="inline-flex h-9 items-center justify-center rounded-lg bg-navy-800 px-3.5 text-sm font-medium text-white shadow-xs transition hover:bg-navy-700 focus:outline-none focus-visible:ring-2 focus-visible:ring-navy-500 dark:bg-navy-600 dark:hover:bg-navy-500"
            >
                Confirm
            </button>
        </div>
    </div>
</dialog>
