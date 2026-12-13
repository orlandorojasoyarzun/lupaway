<x-layouts.app :title="__('admin.title')">
    <section class="mx-auto w-full max-w-xl py-4 sm:py-8">
        <x-back-link />
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ __('admin.title') }}</h1>

        @if (session('admin_role_changed'))
            <p role="status" class="mt-6 rounded border border-line bg-card px-3 py-3 text-sm font-medium text-accent">{{ __('admin.role_changed', ['name' => session('admin_role_changed.name'), 'role' => \App\Enums\UserRole::from(session('admin_role_changed.role'))->label()]) }}</p>
        @endif

        <p class="mt-4 text-sm text-content-muted">{{ trans_choice('admin.users_count', $users->total(), ['count' => $users->total()]) }}</p>

        <ul class="mt-4 space-y-3">
            @foreach ($users as $person)
                <li data-user class="rounded border border-line bg-card px-4 py-3">
                    <span class="block font-medium">{{ $person->name }}</span>
                    <span class="mt-1 flex flex-wrap items-center gap-x-3 text-sm text-content-muted">
                        <span>{{ $person->email }}</span>
                        <span>{{ $person->role->label() }}</span>
                        <span>{{ $person->created_at->locale(app()->getLocale())->isoFormat('LL') }}</span>
                        @if ($person->is(auth()->user()))
                            <span class="font-medium text-accent">{{ __('admin.you') }}</span>
                        @endif
                    </span>
                    <a href="{{ route('admin.users.show', $person) }}" aria-label="{{ __('admin.manage_label', ['name' => $person->name]) }}"
                        class="mt-2 inline-flex min-h-11 items-center rounded text-sm font-medium text-accent underline underline-offset-4 hover:no-underline focus-visible:outline-2 focus-visible:outline-accent">{{ __('admin.manage') }}</a>
                </li>
            @endforeach
        </ul>

        @if ($users->hasPages())
            <nav aria-label="{{ __('admin.pages') }}" class="mt-6 flex justify-between gap-4 text-sm">
                @foreach ([[$users->previousPageUrl(), 'newer'], [$users->nextPageUrl(), 'older']] as [$url, $label])
                    @if ($url)
                        <a href="{{ $url }}" class="inline-flex min-h-11 items-center rounded font-medium text-accent underline underline-offset-4 hover:no-underline focus-visible:outline-2 focus-visible:outline-accent">{{ __('admin.'.$label) }}</a>
                    @else
                        <span></span>
                    @endif
                @endforeach
            </nav>
        @endif
    </section>
</x-layouts.app>
