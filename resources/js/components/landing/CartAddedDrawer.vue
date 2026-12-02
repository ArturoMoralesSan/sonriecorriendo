<script setup lang="ts">
/**
 * Panel lateral al agregar un producto: animación del producto entrando
 * a la bolsa y resumen del carrito (datos compartidos por Inertia), donde
 * se puede cambiar la cantidad o quitar productos.
 */
import { Link, router, usePage } from '@inertiajs/vue3';
import { ArrowRight, Check, Minus, Plus, Trash2, X } from 'lucide-vue-next';
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';

interface CartItem {
    id: number;
    name: string;
    slug: string;
    image: string | null;
    price: number;
    quantity: number;
    stock: number;
    subtotal: number;
}

defineProps<{
    /** Imagen del producto recién agregado. */
    image: string;
    /** Id del producto recién agregado (se resalta en la lista). */
    productId: number;
    resolveImage: (image: string | null) => string;
    formatPrice: (value: number) => string;
}>();

const open = defineModel<boolean>('open', { required: true });

const page = usePage<any>();

const items = computed<CartItem[]>(() => page.props.cart?.items ?? []);
const totalItems = computed(() => Number(page.props.cart?.totalItems ?? 0));
const subtotal = computed(() => Number(page.props.cart?.subtotal ?? 0));

const panel = ref<HTMLElement | null>(null);
let previousFocus: HTMLElement | null = null;

const close = () => {
    open.value = false;
};

/* Un cambio a la vez, para no enviar cantidades desfasadas. */
const updating = ref(false);

const setQuantity = (item: CartItem, quantity: number) => {
    if (updating.value || quantity < 1 || quantity > item.stock) {
        return;
    }

    updating.value = true;

    router.patch(
        '/carrito/actualizar',
        { product_id: item.id, quantity },
        {
            preserveScroll: true,
            onFinish: () => {
                updating.value = false;
            },
        },
    );
};

const removeItem = (item: CartItem) => {
    if (updating.value) {
        return;
    }

    updating.value = true;

    router.delete('/carrito/eliminar', {
        data: { product_id: item.id },
        preserveScroll: true,
        // El botón enfocado desaparece con el producto.
        onSuccess: () => panel.value?.focus(),
        onFinish: () => {
            updating.value = false;
        },
    });
};

const onKeydown = (event: KeyboardEvent) => {
    if (event.key === 'Escape') {
        close();

        return;
    }

    if (event.key !== 'Tab' || !panel.value) {
        return;
    }

    // Mantener el foco dentro del panel.
    const focusable = panel.value.querySelectorAll<HTMLElement>('a[href], button:not(:disabled)');
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    const current = document.activeElement;

    if (!panel.value.contains(current)) {
        event.preventDefault();
        first?.focus();
    } else if (event.shiftKey && (current === first || current === panel.value)) {
        event.preventDefault();
        last?.focus();
    } else if (!event.shiftKey && current === last) {
        event.preventDefault();
        first?.focus();
    }
};

const release = () => {
    document.removeEventListener('keydown', onKeydown);
    document.body.style.removeProperty('overflow');
};

watch(open, async (isOpen) => {
    if (!isOpen) {
        release();
        previousFocus?.focus();

        return;
    }

    previousFocus = document.activeElement as HTMLElement | null;
    document.addEventListener('keydown', onKeydown);
    document.body.style.overflow = 'hidden';
    await nextTick();
    panel.value?.focus();
});

onBeforeUnmount(release);
</script>

<template>
    <Teleport to="body">
        <Transition name="bag-drawer">
            <div v-if="open" class="bag-drawer" @click.self="close">
                <aside
                    ref="panel"
                    class="bag-panel"
                    role="dialog"
                    aria-modal="true"
                    aria-labelledby="bag-title"
                    tabindex="-1"
                >
                    <button
                        type="button"
                        class="bag-close"
                        aria-label="Cerrar resumen"
                        @click="close"
                    >
                        <X :size="19" />
                    </button>

                    <div class="bag-stage">
                        <div class="bag" aria-hidden="true">
                            <span class="bag-handle"></span>
                            <img :src="image" alt="" class="bag-product" />
                            <span class="bag-body"></span>
                            <span v-if="items.length" class="bag-check">
                                <Check :size="22" :stroke-width="3" />
                            </span>
                        </div>

                        <strong id="bag-title">{{ items.length ? '¡Agregado a tu carrito!' : 'Tu carrito' }}</strong>
                    </div>

                    <div class="bag-summary-title">
                        <strong>Resumen del carrito</strong>
                        <span>
                            {{ totalItems }}
                            {{ totalItems === 1 ? 'producto' : 'productos' }}
                        </span>
                    </div>

                    <p v-if="!items.length" class="bag-empty">Tu carrito está vacío.</p>

                    <ul v-else class="bag-items" :aria-busy="updating">
                        <li
                            v-for="(item, index) in items"
                            :key="item.id"
                            :class="{ 'is-new': item.id === productId }"
                            :style="{ '--item-delay': `${1 + Math.min(index, 5) * 0.08}s` }"
                        >
                            <img :src="resolveImage(item.image)" :alt="item.name" />

                            <div>
                                <strong>{{ item.name }}</strong>
                                <span>{{ formatPrice(item.price) }} c/u</span>

                                <span class="bag-quantity">
                                    <button
                                        type="button"
                                        :aria-label="`Disminuir cantidad de ${item.name}`"
                                        :disabled="item.quantity <= 1"
                                        @click="setQuantity(item, item.quantity - 1)"
                                    >
                                        <Minus :size="15" />
                                    </button>

                                    <b aria-live="polite">{{ item.quantity }}</b>

                                    <button
                                        type="button"
                                        :aria-label="`Aumentar cantidad de ${item.name}`"
                                        :disabled="item.quantity >= item.stock"
                                        @click="setQuantity(item, item.quantity + 1)"
                                    >
                                        <Plus :size="15" />
                                    </button>
                                </span>
                            </div>

                            <span class="bag-item-end">
                                <b>{{ formatPrice(item.subtotal) }}</b>

                                <button
                                    type="button"
                                    class="bag-remove"
                                    :aria-label="`Quitar ${item.name} del carrito`"
                                    @click="removeItem(item)"
                                >
                                    <Trash2 :size="15" />
                                    Quitar
                                </button>
                            </span>
                        </li>
                    </ul>

                    <div class="bag-footer">
                        <div v-if="items.length" class="bag-subtotal">
                            <span>Subtotal</span>
                            <strong>{{ formatPrice(subtotal) }} <small>MXN</small></strong>
                        </div>

                        <Link v-if="items.length" href="/carrito" class="bag-go" @click="close">
                            Ver carrito completo
                            <ArrowRight :size="18" />
                        </Link>

                        <button type="button" class="bag-continue" @click="close">
                            Seguir comprando
                        </button>
                    </div>
                </aside>
            </div>
        </Transition>
    </Teleport>
</template>

<style scoped>
.bag-drawer {
    position: fixed;
    inset: 0;
    z-index: 9000;
    display: flex;
    justify-content: flex-end;
    background: rgba(18, 61, 114, 0.45);
    backdrop-filter: blur(3px);
}

.bag-panel {
    position: relative;
    display: flex;
    flex-direction: column;
    width: min(430px, 100%);
    height: 100%;
    overflow-y: auto;
    background: #fff;
    box-shadow: -20px 0 60px rgba(18, 61, 114, 0.25);
    color: #172b4d;
}

.bag-panel:focus {
    outline: none;
}

.bag-close {
    position: absolute;
    top: 16px;
    right: 16px;
    z-index: 5;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 38px;
    height: 38px;
    padding: 0;
    border: 0;
    border-radius: 12px;
    background: rgba(255, 255, 255, 0.2);
    color: #fff;
    cursor: pointer;
}

.bag-close:hover {
    background: rgba(255, 255, 255, 0.34);
}

/* Animación de la bolsa */
.bag-stage {
    flex-shrink: 0;
    padding: 34px 24px 26px;
    overflow: hidden;
    background: linear-gradient(110deg, #249edb 0%, #1769a8 28%, #6753b7 62%, #d94c9a 100%);
    color: #fff;
    text-align: center;
}

.bag-stage > strong {
    display: block;
    margin-top: 18px;
    font-size: 23px;
    font-weight: 800;
    letter-spacing: -0.5px;
    animation: bag-text 0.4s ease 1s backwards;
}

.bag {
    position: relative;
    width: 116px;
    height: 136px;
    margin: 0 auto;
    animation: bag-squash 0.5s ease 0.75s;
    transform-origin: 50% 100%;
}

.bag-handle {
    position: absolute;
    top: 4px;
    left: 50%;
    width: 52px;
    height: 56px;
    border: 6px solid #fff;
    border-bottom: 0;
    border-radius: 30px 30px 0 0;
    transform: translateX(-50%);
}

.bag-product {
    position: absolute;
    top: 48px;
    left: 50%;
    z-index: 1;
    width: 70px;
    height: 70px;
    margin-left: -35px;
    border: 3px solid #fff;
    border-radius: 14px;
    object-fit: cover;
    box-shadow: 0 10px 22px rgba(7, 35, 65, 0.3);
    animation: bag-drop 0.8s cubic-bezier(0.5, 0, 0.75, 0.4) both;
}

.bag-body {
    position: absolute;
    right: 0;
    bottom: 0;
    left: 0;
    z-index: 2;
    height: 96px;
    border-radius: 14px 14px 24px 24px;
    background: linear-gradient(#fff, #eaf6fc);
    box-shadow: 0 16px 30px rgba(7, 35, 65, 0.25);
}

.bag-check {
    position: absolute;
    bottom: 26px;
    left: 50%;
    z-index: 3;
    display: flex;
    align-items: center;
    justify-content: center;
    width: 46px;
    height: 46px;
    margin-left: -23px;
    border-radius: 50%;
    background: linear-gradient(135deg, #1769a8, #d94c9a);
    animation: bag-check 0.45s cubic-bezier(0.3, 1.6, 0.6, 1) 0.95s backwards;
}

/* Resumen */
.bag-summary-title {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    padding: 20px 24px 8px;
}

.bag-summary-title strong {
    font-size: 17px;
    font-weight: 800;
}

.bag-summary-title span {
    color: #64748b;
    font-size: 13px;
}

.bag-items {
    flex: 1 0 auto;
    margin: 0;
    padding: 0 24px;
    list-style: none;
}

.bag-items li {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 12px;
    border-radius: 16px;
    animation: bag-item 0.4s ease var(--item-delay) backwards;
}

.bag-items li.is-new {
    background: #eaf6fc;
}

.bag-items img {
    width: 62px;
    height: 62px;
    flex-shrink: 0;
    border-radius: 12px;
    object-fit: cover;
}

.bag-items div {
    display: flex;
    flex: 1;
    flex-direction: column;
    gap: 3px;
    min-width: 0;
}

.bag-items div strong {
    overflow: hidden;
    font-size: 15px;
    font-weight: 700;
    text-overflow: ellipsis;
    white-space: nowrap;
}

.bag-items div span {
    color: #64748b;
    font-size: 13px;
}

.bag-items div .bag-quantity {
    display: inline-flex;
    align-items: center;
    align-self: flex-start;
    margin-top: 6px;
    border: 1px solid #d5e3ee;
    border-radius: 12px;
    background: #fff;
    color: #172b4d;
}

.bag-quantity button {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 40px;
    height: 40px;
    padding: 0;
    border: 0;
    border-radius: 12px;
    background: transparent;
    color: #1769a8;
    cursor: pointer;
}

.bag-quantity button:hover:not(:disabled) {
    background: #eaf6fc;
}

.bag-quantity button:disabled {
    color: #b6c5d3;
    cursor: not-allowed;
}

.bag-quantity b {
    min-width: 26px;
    font-size: 15px;
    font-weight: 800;
    text-align: center;
}

.bag-item-end {
    display: flex;
    flex-direction: column;
    align-items: flex-end;
    align-self: stretch;
    justify-content: space-between;
}

.bag-item-end b {
    color: #1769a8;
    font-size: 16px;
    font-weight: 800;
}

.bag-remove {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    min-height: 40px;
    padding: 0 6px;
    border: 0;
    border-radius: 10px;
    background: transparent;
    color: #64748b;
    font: inherit;
    font-size: 13px;
    font-weight: 700;
    cursor: pointer;
}

.bag-remove:hover {
    color: #c0265f;
}

.bag-items[aria-busy='true'] {
    opacity: 0.65;
}

.bag-empty {
    flex: 1 0 auto;
    margin: 0;
    padding: 28px 24px;
    color: #64748b;
    text-align: center;
}

.bag-footer {
    position: sticky;
    bottom: 0;
    display: flex;
    flex-direction: column;
    gap: 10px;
    margin-top: 14px;
    padding: 18px 24px 22px;
    border-top: 1px solid #e4edf5;
    background: #fff;
}

.bag-subtotal {
    display: flex;
    align-items: baseline;
    justify-content: space-between;
    margin-bottom: 4px;
}

.bag-subtotal span {
    color: #64748b;
    font-size: 14px;
}

.bag-subtotal strong {
    font-size: 24px;
    font-weight: 800;
}

.bag-subtotal small {
    color: #64748b;
    font-size: 11px;
}

.bag-go,
.bag-continue {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    min-height: 50px;
    border: 0;
    border-radius: 14px;
    font: inherit;
    font-size: 15px;
    font-weight: 800;
    text-decoration: none;
    cursor: pointer;
}

.bag-go {
    background: linear-gradient(90deg, #1769a8 0%, #249edb 58%, #d94c9a 100%);
    box-shadow: 0 10px 22px rgba(36, 158, 219, 0.25);
    color: #fff;
}

.bag-continue {
    background: #f1f6fa;
    color: #1769a8;
}

.bag-continue:hover {
    background: #eaf6fc;
}

.bag-go:focus-visible,
.bag-continue:focus-visible,
.bag-close:focus-visible,
.bag-quantity button:focus-visible,
.bag-remove:focus-visible {
    outline: 3px solid #249edb;
    outline-offset: 2px;
}

/* Entrada y salida del panel */
.bag-drawer-enter-active,
.bag-drawer-leave-active {
    transition: opacity 0.3s ease;
}

.bag-drawer-enter-active .bag-panel,
.bag-drawer-leave-active .bag-panel {
    transition: transform 0.35s cubic-bezier(0.2, 0.7, 0.2, 1);
}

.bag-drawer-enter-from,
.bag-drawer-leave-to {
    opacity: 0;
}

.bag-drawer-enter-from .bag-panel,
.bag-drawer-leave-to .bag-panel {
    transform: translateX(100%);
}

@keyframes bag-drop {
    0% {
        opacity: 0;
        transform: translateY(-130px) rotate(-18deg) scale(1.15);
    }

    35% {
        opacity: 1;
        transform: translateY(-90px) rotate(10deg) scale(1.15);
    }

    100% {
        opacity: 1;
        transform: translateY(0) rotate(0) scale(0.9);
    }
}

@keyframes bag-squash {
    30% {
        transform: scale(1.12, 0.86);
    }

    60% {
        transform: scale(0.95, 1.07);
    }
}

@keyframes bag-check {
    from {
        opacity: 0;
        transform: scale(0);
    }
}

@keyframes bag-text {
    from {
        opacity: 0;
        transform: translateY(10px);
    }
}

@keyframes bag-item {
    from {
        opacity: 0;
        transform: translateX(26px);
    }
}

@media (prefers-reduced-motion: reduce) {
    .bag,
    .bag-product,
    .bag-check,
    .bag-stage > strong,
    .bag-items li {
        animation: none;
    }

    .bag-drawer-enter-active,
    .bag-drawer-leave-active,
    .bag-drawer-enter-active .bag-panel,
    .bag-drawer-leave-active .bag-panel {
        transition: none;
    }
}
</style>
