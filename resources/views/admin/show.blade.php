<x-layouts.app :title="$person->name">
    <section class="mx-auto w-full max-w-xl py-4 sm:py-8">
        <x-back-link :href="route('admin.index')" :label="__('admin.back_to_users')" />
        <h1 class="text-2xl font-semibold text-accent sm:text-3xl">{{ $person->name }}</h1>

        <dl class="mt-6 space-y-4 text-sm">
            <div>
                <dt class="font-medium">{{ __('admin.email') }}</dt>
                <dd class="mt-1 text-content-muted">{{ $person->email }}</dd>
            </div>
            <div>
                <dt class="font-medium">{{ __('admin.role') }}</dt>
                <dd class="mt-1 text-content-muted">{{ $person->role->label() }}</dd>
            </div>
            <div>
                <dt class="font-medium">{{ __('admin.joined') }}</dt>
                <dd class="mt-1 text-content-muted">{{ $person->created_at->locale(app()->getLocale())->isoFormat('LL') }}</dd>
            </div>
        </dl>

        @can('changeRole', $person)
            <form method="POST" action="{{ route('admin.users.role', $person) }}" class="mt-8 space-y-5 border-t border-line pt-6">
                @csrf
                @method('PUT')

                <x-form.select name="role" :label="__('admin.role')" :options="\App\Enums\UserRole::options()" :value="$person->role->value" />

                {{-- What each role can do, so whoever gives one knows what they are giving. --}}
                <dl class="space-y-2 text-sm">
                    @foreach (\App\Enums\UserRole::cases() as $role)
                        <div>
                            <dt class="font-medium">{{ $role->label() }}</dt>
                            <dd class="text-content-muted">{{ $role->description() }}</dd>
                        </div>
                    @endforeach
                </dl>

                <button type="submit" class="min-h-11 w-full rounded bg-accent px-4 font-medium text-on-accent hover:bg-accent/90 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-accent">
                    {{ __('admin.save_role') }}
                </button>
            </form>
        @else
            <p role="note" class="mt-8 rounded border border-line bg-card px-3 py-3 text-sm text-content-muted">{{ __('admin.own_role') }}</p>
        @endcan
    </section>
</x-layouts.app>
