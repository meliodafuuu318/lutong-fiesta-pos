@php
    // Editing an existing, unpaid order ($editTransaction is given) or taking a new one
    $editing = isset($editTransaction);
    $bagName = $editing ? 'editTransaction' : 'createTransaction';
    $bag = $errors->getBag($bagName);
    $oldType = $editing ? $editTransaction->type : old('type', 'WALK IN');
    $itemErrors = collect($bag->get('transaction_items.*'))->flatten()->merge($bag->get('transaction_items'))->unique()->values();

    // Editing: what the order holds now. Items already on it keep the price they were sold at,
    // and the ones that can't be picked from today's menu any more (sold out) stay on the receipt.
    $quotedPrices = $editing
        ? $editTransaction->transactionItems->whereNotNull('quantity')->unique('daily_item_id')->mapWithKeys(fn ($line) => [(string) $line->daily_item_id => (string) $line->unit_price])
        : collect();
    $pickableIds = $editing
        ? $menuByCategory->flatten(1)->filter(fn ($dailyItem) => $dailyItem->status !== 'SOLD OUT')->map(fn ($dailyItem) => (string) $dailyItem->id)
        : collect();
    $editData = $editing ? [
        'quoted' => $quotedPrices->all(),
        'extra' => $editTransaction->transactionItems->unique('daily_item_id')
            ->reject(fn ($line) => $pickableIds->contains((string) $line->daily_item_id))
            ->map(fn ($line) => [
                'id' => (string) $line->daily_item_id,
                'name' => $line->dailyItem?->item?->name ?? 'Item',
                'price' => (string) ($quotedPrices[(string) $line->daily_item_id] ?? $line->dailyItem?->price ?? 0),
            ])->values()->all(),
    ] : null;
    $savedLines = $editing && ! old('transaction_items')
        ? $editTransaction->transactionItems->map(fn ($line) => [
            'daily_item_id' => $line->daily_item_id,
            'quantity' => $line->quantity,
            'unit_price' => $line->unit_price,
        ])
        : collect(old('transaction_items', []));

    // Items already on the receipt when the form opens (or when the server sent it back with errors):
    // a list of {id, quantity} or, for a custom serving, {id, unit_price}
    $initialLines = $savedLines
        ->filter(fn ($line) => is_array($line) && filled($line['daily_item_id'] ?? null))
        ->map(fn ($line) => filled($line['quantity'] ?? null)
            ? ['id' => (string) $line['daily_item_id'], 'quantity' => (int) $line['quantity']]
            : ['id' => (string) $line['daily_item_id'], 'unit_price' => (string) ($line['unit_price'] ?? '')])
        ->values();
    $typeLabel = 'block rounded-lg border-2 border-cream-200 bg-white px-3 py-3 text-center font-bold peer-checked:border-teal-700 peer-checked:bg-teal-700 peer-checked:text-cream-50 peer-focus-visible:outline-3 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-teal-500';
@endphp

<div class="w-full pb-24 lg:pb-8">
    <div class="flex flex-wrap items-center justify-between gap-x-4 gap-y-1">
        <div class="flex items-center gap-3">
            @isset($backUrl)
                <a href="{{ $backUrl }}" aria-label="Back" class="flex size-10 items-center justify-center rounded-lg text-ink-soft hover:bg-cream-100 hover:text-ink">
                    <svg class="size-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M19 12H5M12 19l-7-7 7-7"/>
                    </svg>
                </a>
            @endisset
            <h1 class="font-display text-2xl font-bold text-teal-900 sm:text-3xl">{{ $heading ?? 'New Transaction' }}</h1>
        </div>
        <p class="font-semibold text-ink-soft">{{ $subheading ?? now()->format('l, F j, Y') }}</p>
    </div>

    @if ($bag->has('transaction'))
        <p role="alert" class="mt-4 rounded-lg border-2 border-danger bg-cream-50 px-4 py-3 font-semibold text-danger">{{ $bag->first('transaction') }}</p>
    @endif

    <form
        id="order-form"
        method="POST"
        action="{{ $editing ? route('transactions.update', $editTransaction) : route('transactions.store') }}"
        data-initial-lines="{{ $initialLines->toJson() }}"
        @if ($editing) data-mode="edit" data-edit="{{ json_encode($editData) }}" @endif
        class="mt-6 grid grid-cols-1 gap-6 lg:grid-cols-2 lg:items-start"
    >
        @csrf
        @if ($editing)
            @method('PUT')
            <input type="hidden" name="from" value="{{ $from ?? '' }}">
        @endif
        {{-- The receipt's lines are written in here as transaction_items[...] fields --}}
        <div data-line-inputs hidden></div>

        {{-- ============ Left: the menu, then how the order is taken ============ --}}
        <div class="min-w-0 space-y-6">
            <section class="rounded-xl border-2 border-cream-200 bg-cream-50">
                <div class="border-b-2 border-cream-200 px-5 py-3">
                    <h2 class="font-display text-xl font-bold text-teal-900">Menu</h2>
                    <p class="text-sm text-ink-soft">Tap an item to add it to the receipt.</p>
                </div>
                <div class="px-5 py-4">
                    @if ($categories->isEmpty())
                        <p class="rounded-xl border-2 border-dashed border-cream-200 px-6 py-10 text-center text-ink-soft">
                            {{ $emptyMenuMessage ?? "There's nothing on today's menu yet. Ask an admin to add items to the menu." }}
                        </p>
                    @else
                        <div data-tabs>
                            <div role="tablist" aria-label="Item categories" class="flex gap-2 overflow-x-auto pb-3">
                                @foreach ($categories as $category)
                                    <button
                                        type="button"
                                        role="tab"
                                        id="tab-{{ $category->id }}"
                                        aria-controls="panel-{{ $category->id }}"
                                        aria-selected="{{ $loop->first ? 'true' : 'false' }}"
                                        tabindex="{{ $loop->first ? 0 : -1 }}"
                                        class="shrink-0 cursor-pointer rounded-full border-2 border-cream-200 bg-white px-5 py-2 font-bold text-ink hover:border-teal-500 aria-selected:border-teal-700 aria-selected:bg-teal-700 aria-selected:text-cream-50"
                                    >{{ $category->name }}</button>
                                @endforeach
                            </div>

                            @foreach ($categories as $category)
                                <div
                                    role="tabpanel"
                                    id="panel-{{ $category->id }}"
                                    aria-labelledby="tab-{{ $category->id }}"
                                    tabindex="0"
                                    @unless ($loop->first) hidden @endunless
                                >
                                    <ul class="grid grid-cols-2 gap-3 xl:grid-cols-3">
                                        @foreach ($menuByCategory[$category->id] as $dailyItem)
                                            <li>
                                                @if ($dailyItem->status === 'SOLD OUT')
                                                    <div class="flex h-full flex-col justify-between gap-3 rounded-xl border-2 border-t-4 border-ink/10 border-t-ink/20 bg-ink/5 p-3 opacity-60 grayscale">
                                                        <div>
                                                            <p class="font-display text-base font-bold leading-snug text-ink">{{ $dailyItem->item->name }}</p>
                                                            <span class="mt-1 inline-block rounded bg-ink px-2 py-0.5 text-xs font-bold text-cream-50">Sold out</span>
                                                        </div>
                                                        <p class="font-bold text-teal-700">₱{{ number_format($dailyItem->price, 2) }}</p>
                                                    </div>
                                                @else
                                                    <button
                                                        type="button"
                                                        data-pick-item
                                                        data-id="{{ $dailyItem->id }}"
                                                        data-name="{{ $dailyItem->item->name }}"
                                                        data-price="{{ $dailyItem->price }}"
                                                        aria-label="Add {{ $dailyItem->item->name }}, ₱{{ number_format($dailyItem->price, 2) }}"
                                                        class="relative flex h-full w-full cursor-pointer flex-col justify-between gap-3 rounded-xl border-2 border-t-4 border-cream-200 border-t-amber-500 bg-white p-3 text-left transition hover:border-teal-500 hover:border-t-amber-500 active:scale-[0.98] data-[selected=true]:border-teal-600 data-[selected=true]:border-t-teal-600 data-[selected=true]:bg-teal-100/50"
                                                    >
                                                        <span class="pr-6 font-display text-base font-bold leading-snug text-ink">{{ $dailyItem->item->name }}</span>
                                                        <span class="font-bold text-teal-700">₱{{ number_format($dailyItem->price, 2) }}</span>
                                                        <span data-line-badge hidden class="absolute right-2 top-2 min-w-6 rounded-full bg-teal-700 px-1.5 py-0.5 text-center text-xs font-bold text-cream-50"></span>
                                                    </button>
                                                @endif
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </section>

            {{-- Order type, with the fields that go with it --}}
            <section class="rounded-xl border-2 border-cream-200 bg-cream-50">
                <div class="border-b-2 border-cream-200 px-5 py-3">
                    <h2 class="font-display text-xl font-bold text-teal-900">Order Details</h2>
                </div>
                <div class="space-y-5 px-5 py-4">
                    @if ($editing)
                        {{-- The type can't change after the order was taken (cancel it and take a new one). --}}
                        <div>
                            <p class="text-xs font-bold uppercase tracking-wide text-ink-soft">Transaction type</p>
                            <p class="mt-1 font-display text-lg font-bold text-ink">{{ $editTransaction->type === 'DELIVERY' ? 'Delivery' : 'Walk In' }}</p>
                            <input type="radio" name="type" value="{{ $editTransaction->type }}" checked disabled class="sr-only" tabindex="-1" aria-hidden="true">
                        </div>
                    @else
                    <div>
                        <fieldset class="grid grid-cols-2 gap-2">
                            <legend class="sr-only">Transaction type</legend>
                            <label class="cursor-pointer">
                                <input type="radio" name="type" value="WALK IN" class="peer sr-only" @checked($oldType === 'WALK IN')>
                                <span class="{{ $typeLabel }}">Walk In</span>
                            </label>
                            <label class="cursor-pointer">
                                <input type="radio" name="type" value="DELIVERY" class="peer sr-only" @checked($oldType === 'DELIVERY')>
                                <span class="{{ $typeLabel }}">Delivery</span>
                            </label>
                        </fieldset>
                        @error('type', $bagName)
                            <p class="mt-2 text-sm font-semibold text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                    @endif

                    {{-- Delivery: address --}}
                    <div data-section="DELIVERY" hidden>
                        <label for="delivery-address" class="block text-xs font-bold uppercase tracking-wide text-ink-soft">Delivery Address</label>
                        <div class="relative mt-1">
                            <textarea
                                id="delivery-address" name="address" rows="3" maxlength="500" required
                                role="combobox" autocomplete="off" aria-autocomplete="list" aria-expanded="false" aria-controls="delivery-address-list"
                                data-suggest-url="{{ route('delivery-addresses.index') }}"
                                class="w-full rounded-lg border-2 bg-white px-3 py-2.5 text-base font-semibold text-ink @error('address', $bagName) border-danger @else border-cream-200 focus:border-teal-500 @enderror"
                            >{{ old('address', $editing ? $editTransaction->delivery?->address : null) }}</textarea>
                            <ul id="delivery-address-list" role="listbox" aria-label="Previous delivery addresses" data-address-list hidden class="absolute inset-x-0 top-full z-20 mt-1 max-h-56 overflow-y-auto rounded-lg border-2 border-cream-200 bg-white shadow-lg"></ul>
                        </div>
                        @error('address', $bagName)
                            <p class="mt-1.5 text-sm font-semibold text-danger" role="alert">{{ $message }}</p>
                        @enderror

                        <label for="delivery-fee" class="mt-4 block text-xs font-bold uppercase tracking-wide text-ink-soft">Delivery Fee <span class="font-semibold normal-case tracking-normal">(optional)</span></label>
                        <div class="relative mt-1">
                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center font-bold text-ink-soft">₱</span>
                            <input
                                id="delivery-fee" name="delivery_fee" type="number" inputmode="decimal" step="0.01" min="0" placeholder="0.00"
                                value="{{ old('delivery_fee', $editing && (float) $editTransaction->delivery?->delivery_fee > 0 ? $editTransaction->delivery->delivery_fee : null) }}"
                                class="w-full rounded-lg border-2 bg-white py-2.5 pl-8 pr-3 text-base font-bold text-ink @error('delivery_fee', $bagName) border-danger @else border-cream-200 focus:border-teal-500 @enderror"
                            >
                        </div>
                        <p class="mt-1 text-xs text-ink-soft">Leave blank for free delivery.</p>
                        @error('delivery_fee', $bagName)
                            <p class="mt-1.5 text-sm font-semibold text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Payment: always for a walk in, optional for a delivery that was pre-paid.
                         Not when editing: an order can only be edited while nothing has been paid. --}}
                    @unless ($editing)
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <p data-payment-optional hidden class="text-sm text-ink-soft sm:col-span-2">Payment is optional. Only fill it in if the customer already paid for the delivery.</p>
                        <div>
                            <label for="payment-method" class="block text-xs font-bold uppercase tracking-wide text-ink-soft">Payment Method</label>
                            <select
                                id="payment-method" name="payment_method" required
                                class="mt-1 w-full cursor-pointer rounded-lg border-2 bg-white px-3 py-2.5 text-base font-semibold text-ink @error('payment_method', $bagName) border-danger @else border-cream-200 focus:border-teal-500 @enderror"
                            >
                                <option value="CASH" @selected(old('payment_method', 'CASH') === 'CASH')>Cash</option>
                                <option value="GCASH" @selected(old('payment_method') === 'GCASH')>GCash</option>
                                <option value="BANK TRANSFER" @selected(old('payment_method') === 'BANK TRANSFER')>Bank Transfer</option>
                            </select>
                            @error('payment_method', $bagName)
                                <p class="mt-1.5 text-sm font-semibold text-danger" role="alert">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <label for="payment-amount" class="block text-xs font-bold uppercase tracking-wide text-ink-soft">Amount Paid</label>
                            <div class="mt-1 flex gap-2">
                                <div class="relative min-w-0 flex-1">
                                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center font-bold text-ink-soft">₱</span>
                                    <input
                                        id="payment-amount" name="payment_amount" type="number" inputmode="decimal" step="0.01" min="0" required
                                        value="{{ old('payment_amount') }}"
                                        class="w-full rounded-lg border-2 bg-white py-2.5 pl-8 pr-3 text-base font-bold text-ink @error('payment_amount', $bagName) border-danger @else border-cream-200 focus:border-teal-500 @enderror"
                                    >
                                </div>
                                <button type="button" data-use-total class="shrink-0 cursor-pointer rounded-lg border-2 border-cream-200 bg-white px-3 text-sm font-bold text-teal-700 hover:border-teal-500">Exact</button>
                            </div>
                            @error('payment_amount', $bagName)
                                <p class="mt-1.5 text-sm font-semibold text-danger" role="alert">{{ $message }}</p>
                            @enderror
                        </div>
                    </div>
                    @endunless

                    {{-- Note (walk in and delivery) --}}
                    <div>
                        <label for="transaction-note" class="block text-xs font-bold uppercase tracking-wide text-ink-soft">Note <span class="font-semibold normal-case tracking-normal">(optional)</span></label>
                        <textarea
                            id="transaction-note" name="note" rows="2" maxlength="500"
                            class="mt-1 w-full rounded-lg border-2 bg-white px-3 py-2.5 text-base font-semibold text-ink @error('note', $bagName) border-danger @else border-cream-200 focus:border-teal-500 @enderror"
                        >{{ old('note', $editing ? $editTransaction->note : null) }}</textarea>
                        @error('note', $bagName)
                            <p class="mt-1.5 text-sm font-semibold text-danger" role="alert">{{ $message }}</p>
                        @enderror
                    </div>
                </div>
            </section>
        </div>

        {{-- ============ Right: the receipt, and the button that creates the transaction ============ --}}
        <aside id="receipt" class="min-w-0 scroll-mt-20 lg:sticky lg:top-20">
            <div class="rounded-xl border-2 border-cream-200 bg-white p-5 shadow-sm">
                <div class="flex justify-center">
                    <img src="{{ asset('images/favicon.png') }}" alt="" class="h-14 w-auto">
                </div>
                <div class="mt-4 text-center">
                    <p class="font-display text-lg font-bold text-teal-900">Receipt</p>
                    <p class="mt-1 text-xs text-ink-soft">{{ $editing ? $editTransaction->transaction_date->format('M j, Y') : now()->format('M j, Y') }}</p>
                </div>

                <div class="mt-4 border-t border-dashed border-cream-200 pt-4">
                    <p class="text-xs font-bold uppercase tracking-wide text-ink-soft">Items</p>
                    <p data-receipt-empty class="mt-2 text-sm text-ink-soft">No items yet. Tap an item on the menu to add it.</p>
                    <ul data-receipt-items class="mt-2 space-y-2"></ul>
                    <p data-items-error role="alert" class="mt-3 text-sm font-semibold text-danger" @if ($itemErrors->isEmpty()) hidden @endif>{{ $itemErrors->implode(' ') }}</p>
                </div>

                <div class="mt-4 space-y-1 border-t border-dashed border-cream-200 pt-4 text-sm">
                    <div data-receipt-fee-rows hidden class="space-y-1">
                        <div class="flex items-center justify-between">
                            <p class="text-ink-soft">Subtotal</p>
                            <p class="font-semibold text-ink" data-receipt-subtotal>₱0.00</p>
                        </div>
                        <div class="flex items-center justify-between">
                            <p class="text-ink-soft">Delivery Fee</p>
                            <p class="font-semibold text-ink" data-receipt-fee>Free</p>
                        </div>
                    </div>
                    <div class="flex items-center justify-between">
                        <p class="text-ink-soft">Total</p>
                        <p class="font-display text-xl font-bold text-teal-700" data-receipt-total>₱0.00</p>
                    </div>
                    <div data-receipt-payment class="space-y-1">
                        <div class="flex items-center justify-between">
                            <p class="text-ink-soft" data-receipt-method>Cash</p>
                            <p class="font-semibold text-ink" data-receipt-amount>—</p>
                        </div>
                        <div class="flex items-center justify-between" data-receipt-diff hidden>
                            <p class="text-ink-soft" data-receipt-diff-label>Change</p>
                            <p class="font-bold text-ink" data-receipt-diff-value>₱0.00</p>
                        </div>
                    </div>
                    <div data-receipt-delivery hidden>
                        <p class="text-xs font-bold uppercase tracking-wide text-ink-soft">Deliver To</p>
                        <p class="mt-1 break-words text-ink" data-receipt-address>—</p>
                    </div>
                </div>
            </div>

            <button
                type="submit"
                class="mt-4 w-full cursor-pointer rounded-lg bg-amber-500 px-5 py-3 font-display text-lg font-bold leading-tight text-ink shadow-[0_4px_0_0_var(--color-amber-600)] transition hover:bg-amber-400 active:translate-y-[2px] active:shadow-[0_2px_0_0_var(--color-amber-600)]"
            >{{ $editing ? 'Save Changes' : 'Create Transaction' }}</button>
        </aside>
    </form>
</div>

{{-- Phones: the receipt is below everything, so keep the total in reach --}}
<div class="fixed inset-x-0 bottom-0 z-10 flex h-20 items-center justify-between gap-3 border-t-2 border-cream-200 bg-cream-50 px-4 transition-[left] duration-200 sm:px-8 lg:hidden">
    <p class="text-sm font-semibold leading-tight text-ink-soft">
        <span data-receipt-count>No items</span>
        <span class="block font-display text-2xl font-bold text-teal-700" data-receipt-total>₱0.00</span>
    </p>
    <a href="#receipt" class="rounded-lg border-2 border-teal-700 px-5 py-3 font-display text-base font-bold leading-tight text-teal-700 hover:bg-teal-700 hover:text-cream-50">View Receipt</a>
</div>

{{-- How many? --}}
<dialog
    id="quantity-dialog"
    aria-labelledby="quantity-dialog-title"
    class="m-auto w-[min(22rem,calc(100%-2rem))] rounded-2xl border-2 border-cream-200 bg-cream-50 p-0 text-ink shadow-2xl backdrop:bg-ink/50"
>
    <div class="p-5">
        <p class="text-sm font-bold uppercase tracking-wide text-ink-soft">Add to receipt</p>
        <h2 id="quantity-dialog-title" data-quantity-name class="font-display text-2xl font-bold leading-tight text-teal-900"></h2>
        <p data-quantity-price class="mt-0.5 font-bold text-teal-700"></p>
        <p data-quantity-existing hidden class="mt-1 text-sm font-semibold text-ink-soft"></p>

        {{-- By quantity (a number of the usual servings) or custom serving (an amount of money's worth) --}}
        <fieldset class="mt-5">
            <legend class="sr-only">How is it sold?</legend>
            <div class="grid grid-cols-2 gap-1 rounded-xl bg-cream-100 p-1">
                <label class="cursor-pointer">
                    <input type="radio" name="serving-mode" value="quantity" data-serving-mode class="peer sr-only" checked>
                    <span class="block rounded-lg px-3 py-2 text-center text-sm font-bold text-ink-soft peer-checked:bg-white peer-checked:text-teal-900 peer-checked:shadow-sm peer-focus-visible:outline-3 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-teal-500">By quantity</span>
                </label>
                <label class="cursor-pointer">
                    <input type="radio" name="serving-mode" value="price" data-serving-mode class="peer sr-only">
                    <span class="block rounded-lg px-3 py-2 text-center text-sm font-bold text-ink-soft peer-checked:bg-white peer-checked:text-teal-900 peer-checked:shadow-sm peer-focus-visible:outline-3 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-teal-500">Custom serving</span>
                </label>
            </div>
        </fieldset>

        <div data-serving-panel="quantity" class="mt-4">
            <label for="quantity-input" class="block text-sm font-bold">Quantity</label>
            <div class="mt-1.5 flex items-center gap-2">
                <button type="button" data-quantity-minus aria-label="Decrease quantity" class="flex size-12 shrink-0 cursor-pointer items-center justify-center rounded-lg border-2 border-cream-200 bg-white text-2xl font-bold leading-none hover:border-teal-500">−</button>
                <input
                    id="quantity-input" data-quantity-input type="number" inputmode="numeric" min="1" max="99" value="1"
                    class="w-full min-w-0 rounded-lg border-2 border-cream-200 bg-white py-3 text-center text-xl font-bold text-ink [appearance:textfield] focus:border-teal-500 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                >
                <button type="button" data-quantity-plus aria-label="Increase quantity" class="flex size-12 shrink-0 cursor-pointer items-center justify-center rounded-lg border-2 border-cream-200 bg-white text-2xl font-bold leading-none hover:border-teal-500">+</button>
            </div>
        </div>

        <div data-serving-panel="price" class="mt-4" hidden>
            <label for="serving-price-input" class="block text-sm font-bold">Price of this serving</label>
            <div class="relative mt-1.5">
                <span class="pointer-events-none absolute inset-y-0 left-4 flex items-center text-xl font-bold text-ink-soft">₱</span>
                <input
                    id="serving-price-input" data-serving-price-input type="number" inputmode="decimal" step="0.01" min="0.01" max="99999.99" placeholder="0.00"
                    class="w-full min-w-0 rounded-lg border-2 border-cream-200 bg-white py-3 pl-10 pr-3 text-xl font-bold text-ink [appearance:textfield] focus:border-teal-500 [&::-webkit-inner-spin-button]:appearance-none [&::-webkit-outer-spin-button]:appearance-none"
                >
            </div>
            <p data-serving-error role="alert" hidden class="mt-1.5 text-sm font-semibold text-danger">Enter a price greater than zero.</p>
            <p class="mt-1.5 text-sm text-ink-soft">For a portion sold by amount instead of by the plate, like ₱50 worth.</p>
        </div>

        <div class="mt-4 flex items-center justify-between border-t border-dashed border-cream-200 pt-3">
            <p class="font-semibold text-ink-soft">Subtotal</p>
            <p data-quantity-total class="font-display text-xl font-bold text-ink"></p>
        </div>

        <div class="mt-5 grid grid-cols-2 gap-2">
            <button type="button" data-dialog-close class="cursor-pointer rounded-lg border-2 border-cream-200 bg-white px-4 py-3 font-bold hover:border-teal-500">Cancel</button>
            <button type="button" data-quantity-confirm class="cursor-pointer rounded-lg bg-amber-500 px-4 py-3 font-bold text-ink hover:bg-amber-400">Add to Receipt</button>
        </div>
    </div>
</dialog>

@include('transactions.partials.confirm-dialog', [
    'confirmTitle' => $editing ? 'Save Changes?' : 'Create Transaction?',
    'confirmLabel' => $editing ? 'Save Changes' : 'Create Transaction',
])
