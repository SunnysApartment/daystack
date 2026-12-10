<div>
    @foreach ($circles as $circle)
        <section class="panel" wire:key="circle-{{ $circle->id }}">
            <h2 class="entry-title"><a href="{{ route('shared.show', $circle) }}">{{ $circle->name }}</a></h2>
            <p class="muted">{{ $circle->members->pluck('name')->join(', ', ' and ') }}</p>
        </section>
    @endforeach

    <form wire:submit="create" class="entry-editor">
        <h2 class="page-title">Start a shared journal</h2>
        <p>For you and a partner, your family, or old friends. Up to {{ \App\Models\Circle::MAX_MEMBERS }} people.</p>
        <label for="circle-name">What should it be called?</label>
        <input id="circle-name" type="text" wire:model="name" maxlength="80" placeholder="Our house" dir="auto" autocomplete="off">
        @error('name') <p class="error" role="alert">{{ $message }}</p> @enderror
        <div class="actions"><button type="submit" class="button go">Start it</button></div>
    </form>
</div>
