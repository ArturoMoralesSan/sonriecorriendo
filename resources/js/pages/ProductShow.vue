<script setup lang="ts">
import { Head, Link, router, usePage } from '@inertiajs/vue3';
import {
    ArrowLeft,
    Check,
    Minus,
    Plus,
    ShoppingBag,
    ShoppingCart,
} from 'lucide-vue-next';
import { computed, ref } from 'vue';

import CartAddedDrawer from '@/components/landing/CartAddedDrawer.vue';
import LandingFooter from '@/components/landing/LandingFooter.vue';
import LandingHeader from '@/components/landing/LandingHeader.vue';

interface Product {
    id: number;
    name: string;
    slug: string;
    description: string | null;
    image: string | null;
    type: string | null;
    year: number | null;
    price: number | string;
    stock: number;
    is_active: boolean;
}

const props = defineProps<{
    product: Product;
}>();

const quantity = ref(1);
const addingToCart = ref(false);
const showSummary = ref(false);

const page = usePage<any>();

const price = computed(() => {
    const value = Number(props.product.price);

    return Number.isFinite(value) ? value : 0;
});

const total = computed(() => {
    return price.value * quantity.value;
});

const imageUrl = (image: string | null): string => {
    if (!image) {
        return 'https://images.pexels.com/photos/6311387/pexels-photo-6311387.jpeg?auto=compress&cs=tinysrgb&w=1200';
    }

    if (
        image.startsWith('http://') ||
        image.startsWith('https://')
    ) {
        return image;
    }

    return `/storage/${image}`;
};

const formatPrice = (value: number): string => {
    return `$${value.toLocaleString('es-MX', {
        minimumFractionDigits: 0,
        maximumFractionDigits: 2,
    })}`;
};

const hasStock = computed(() => {
    return props.product.stock > 0;
});

const stockLabel = computed(() => {
    if (props.product.stock <= 0) {
        return 'Agotado';
    }

    if (props.product.stock <= 5) {
        return `Últimas ${props.product.stock} piezas`;
    }

    return 'Disponible';
});

const increaseQuantity = () => {
    if (quantity.value >= props.product.stock) {
        return;
    }

    quantity.value++;
};

const decreaseQuantity = () => {
    if (quantity.value > 1) {
        quantity.value--;
    }
};

const addToCart = () => {
    if (
        !hasStock.value ||
        addingToCart.value ||
        quantity.value < 1
    ) {
        return;
    }

    addingToCart.value = true;

    router.post(
        '/carrito/agregar',
        {
            product_id: props.product.id,
            quantity: quantity.value,
        },
        {
            preserveScroll: true,

            onSuccess: () => {
                // Si se agotó, el servidor no lo agrega.
                const items: { id: number }[] = page.props.cart?.items ?? [];

                showSummary.value = items.some(
                    (item) => item.id === props.product.id,
                );
            },

            onFinish: () => {
                addingToCart.value = false;
            },
        },
    );
};
</script>

<template>
    <Head :title="product.name">
        <meta
            name="description"
            :content="
                product.description ||
                `Compra ${product.name} en Sonríe Corriendo.`
            "
        />

        <link rel="preconnect" href="https://fonts.googleapis.com" />
        <link rel="preconnect" href="https://fonts.gstatic.com" />
        <link
            href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&display=swap"
            rel="stylesheet"
        />
    </Head>

    <div class="product-page">
        <LandingHeader />

        <CartAddedDrawer
            v-model:open="showSummary"
            :image="imageUrl(product.image)"
            :product-id="product.id"
            :resolve-image="imageUrl"
            :format-price="formatPrice"
        />

        <main>
            <section class="product-hero">
                <div class="product-container">
                    <div class="product-layout">
                        <!-- IMAGEN -->
                        <div class="product-image-wrapper">
                            <div class="product-image">
                                <img
                                    :src="imageUrl(product.image)"
                                    :alt="product.name"
                                />
                            </div>
                        </div>

                        <!-- INFORMACIÓN -->
                        <div class="product-info">
                            <span
                                v-if="product.type"
                                class="product-type"
                            >
                                {{ product.type }}
                            </span>

                            <h1>
                                {{ product.name }}
                            </h1>

                            <div
                                v-if="product.year"
                                class="product-year"
                            >
                                {{ product.year }}
                            </div>

                            <div class="product-price">
                                {{ formatPrice(price) }}

                                <span>MXN</span>
                            </div>

                            <div
                                v-if="product.description"
                                class="product-description"
                            >
                                <p>
                                    {{ product.description }}
                                </p>
                            </div>

                            <div class="product-status">
                                <span
                                    class="status-dot"
                                    :class="{
                                        'is-empty': !hasStock,
                                    }"
                                ></span>

                                {{ stockLabel }}
                            </div>

                            <!-- COMPRA -->
                            <div
                                v-if="hasStock"
                                class="product-purchase"
                            >
                                <div class="quantity-label">
                                    Cantidad
                                </div>

                                <div class="purchase-row">
                                    <div class="quantity-control">
                                        <button
                                            type="button"
                                            aria-label="Disminuir cantidad"
                                            :disabled="
                                                quantity <= 1 ||
                                                addingToCart
                                            "
                                            @click="decreaseQuantity"
                                        >
                                            <Minus :size="16" />
                                        </button>

                                        <span>
                                            {{ quantity }}
                                        </span>

                                        <button
                                            type="button"
                                            aria-label="Aumentar cantidad"
                                            :disabled="
                                                quantity >= product.stock ||
                                                addingToCart
                                            "
                                            @click="increaseQuantity"
                                        >
                                            <Plus :size="16" />
                                        </button>
                                    </div>

                                    <button
                                        type="button"
                                        class="add-cart-button"
                                        :disabled="addingToCart"
                                        @click="addToCart"
                                    >
                                        <ShoppingCart
                                            :size="19"
                                        />

                                        <span v-if="!addingToCart">
                                            Agregar al carrito
                                        </span>

                                        <span v-else>
                                            Agregando...
                                        </span>
                                    </button>
                                </div>

                                <div class="purchase-total">
                                    <span>Total</span>

                                    <strong>
                                        {{ formatPrice(total) }}
                                        MXN
                                    </strong>
                                </div>
                            </div>

                            <!-- AGOTADO -->
                            <div
                                v-else
                                class="sold-out"
                            >
                                <ShoppingBag :size="18" />

                                Producto agotado
                            </div>

                            <!-- BENEFICIOS -->
                            <div class="product-features">
                                <div class="feature">
                                    <span class="feature-icon">
                                        <Check :size="16" />
                                    </span>

                                    <div>
                                        <strong>
                                            Compra segura
                                        </strong>

                                        <span>
                                            Proceso protegido y confiable
                                        </span>
                                    </div>
                                </div>

                                <div class="feature">
                                    <span class="feature-icon">
                                        <Check :size="16" />
                                    </span>

                                    <div>
                                        <strong>
                                            Producto oficial
                                        </strong>

                                        <span>
                                            Artículos de Sonríe Corriendo
                                        </span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- INFORMACIÓN -->
            <section class="product-details">
                <div class="product-container">
                    <div class="details-card">
                        <div>
                            <h2>
                                Lleva contigo la experiencia
                            </h2>
                        </div>

                        <p>
                            Encuentra productos oficiales para acompañarte
                            dentro y fuera de nuestras carreras.
                        </p>
                    </div>
                </div>
            </section>
        </main>

        <LandingFooter />
    </div>
</template>

<style scoped>
/* =========================================================
   BASE
   ========================================================= */

.product-page {
    font-family: Inter, system-ui, sans-serif;
    --blue-deep: #12558c;
    --blue: #1769a8;
    --blue-light: #249edb;
    --pink: #d94c9a;
    --pink-light: #f48bb0;

    --text: #172b4d;
    --muted: #64748b;
    --border: #e1ebf3;
    --bg: #f8fafc;

    width: 100%;
    min-height: 100vh;

    overflow-x: hidden;
    overflow-x: clip; /* recorta sin crear un segundo scroll vertical */

    background: var(--bg);
    color: var(--text);
}

.product-container {
    width: min(1280px, calc(100% - 48px));
    margin: 0 auto;
}


/* =========================================================
   HERO
   ========================================================= */

.product-hero {
    padding: 64px 0 80px;

    background: linear-gradient(115deg, #f5fbff 0%, #ffffff 52%, #fff6fb 100%);
    position: relative;
    overflow: hidden;
}

.product-back {
    display: inline-flex;
    align-items: center;

    gap: 7px;

    margin-bottom: 30px;

    color: var(--blue);

    font-size: 15px;
    font-weight: 700;

    text-decoration: none;

    transition:
        color 0.2s ease,
        transform 0.2s ease;
}

.product-back:hover {
    color: var(--pink);
    transform: translateX(-3px);
}


/* =========================================================
   LAYOUT
   ========================================================= */

.product-layout {
    display: grid;

    grid-template-columns: minmax(0, 1.05fr) minmax(400px, 0.95fr);

    gap: 48px;

    align-items: center;
}


/* =========================================================
   IMAGE
   ========================================================= */

.product-image-wrapper {
    position: relative;

    min-width: 0;
}

.product-image {
    position: relative;

    width: 100%;
    aspect-ratio: 1 / 0.92;

    display: flex;
    align-items: center;
    justify-content: center;

    overflow: hidden;

    border: 0;
    border-radius: 24px;

    background: linear-gradient(135deg, #eaf6fc 0%, #ffffff 48%, #fdeff6 100%);

    box-shadow: 0 22px 42px rgba(18, 61, 114, 0.14);
}

.product-image::before {
    content: '';

    position: absolute;

    width: 460px;
    height: 460px;

    right: -170px;
    top: -190px;

    border-radius: 50%;

    background: linear-gradient(135deg, rgba(36, 158, 219, 0.2), rgba(217, 76, 154, 0.22));
}

.product-image img {
    position: relative;
    z-index: 1;

    width: 100%;
    height: 100%;

    object-fit: contain;

    padding: 35px;

    transition: transform 0.4s ease;
}

.product-image:hover img {
    transform: scale(1.025);
}


/* =========================================================
   INFO
   ========================================================= */

.product-info {
    min-width: 0;
}

.product-type {
    display: inline-flex;
    align-items: center;

    margin-bottom: 16px;
    padding: 9px 16px;

    border-radius: 999px;

    background: linear-gradient(110deg, #1769a8, #6753b7);

    color: #fff;

    font-size: 13px;
    font-weight: 800;

    letter-spacing: 0.7px;
    text-transform: uppercase;
}

.product-info h1 {
    margin: 0;

    color: transparent;

    font-size: clamp(42px, 5vw, 60px);
    line-height: 1.08;
    letter-spacing: -1.5px;

    font-weight: 800;
    padding-bottom: 0.1em;
    overflow-wrap: anywhere;
    width: fit-content;
    max-width: 100%;
    background: var(--landing-gradient-logo);
    background-clip: text;
    -webkit-background-clip: text;
}

.product-price {
    margin-top: 18px;

    color: #123d72;

    font-size: 44px;
    line-height: 1;

    font-weight: 800;
    letter-spacing: -1px;
}

.product-price span {
    margin-left: 4px;

    color: #5d7594;

    font-size: 16px;
    font-weight: 700;
}


/* =========================================================
   YEAR BADGE
   ========================================================= */

.product-year {
    display: inline-flex;
    align-items: center;

    margin-top: 10px;
    padding: 8px 14px;

    border: 1px solid #dce5ef;
    border-radius: 999px;

    background: #fff;

    color: #1769a8;

    font-size: 14px;
    line-height: 1;

    font-weight: 800;

    letter-spacing: 0.5px;
}

.product-description {
    max-width: 570px;

    margin-top: 20px;
}

.product-description p {
    margin: 0;

    color: #4a617d;

    font-size: 17px;
    line-height: 1.7;
    overflow-wrap: anywhere;
}

.product-status {
    display: flex;
    align-items: center;

    gap: 7px;

    margin-top: 17px;

    color: #3f6d5d;

    font-size: 15px;
    font-weight: 700;
}

.status-dot {
    width: 8px;
    height: 8px;

    border-radius: 50%;

    background: #18b89a;
}

.status-dot.is-empty {
    background: #e83e4d;
}


/* =========================================================
   PURCHASE
   ========================================================= */

.product-purchase {
    margin-top: 27px;
    padding-top: 23px;

    border-top: 0;
    position: relative;
    overflow: hidden;
    padding: 30px 26px 26px;
    border-radius: 20px;
    background: #fff;
    box-shadow: 0 10px 25px rgba(18, 61, 114, 0.1);
}

.quantity-label {
    margin-bottom: 9px;

    color: #123d72;

    font-size: 13px;
    font-weight: 800;

    letter-spacing: 0.5px;
    text-transform: uppercase;
}

.purchase-row {
    display: flex;
    align-items: stretch;

    gap: 10px;
}

.quantity-control {
    display: flex;
    align-items: center;

    height: 54px;

    border: 1px solid #d6e2eb;
    border-radius: 14px;

    background: #fff;
}

.quantity-control button {
    width: 48px;
    height: 100%;

    display: flex;
    align-items: center;
    justify-content: center;

    border: 0;

    background: transparent;

    color: var(--blue);

    cursor: pointer;

    transition:
        color 0.2s ease,
        opacity 0.2s ease;
}

.quantity-control button:hover:not(:disabled) {
    color: var(--pink);
}

.quantity-control button:disabled {
    cursor: not-allowed;

    opacity: 0.35;
}

.quantity-control span {
    min-width: 32px;

    text-align: center;

    color: var(--text);

    font-size: 18px;
    font-weight: 800;
}


/* =========================================================
   ADD TO CART
   ========================================================= */

.add-cart-button {
    flex: 1;

    min-height: 54px;

    display: flex;
    align-items: center;
    justify-content: center;

    gap: 8px;

    padding: 0 20px;

    border: 0;
    border-radius: 14px;

    background: linear-gradient(110deg, #249edb 0%, #1769a8 28%, #6753b7 62%, #d94c9a 100%);

    color: #fff;

    font-size: 17px;
    font-weight: 800;

    cursor: pointer;

    box-shadow:
        0 8px 20px rgba(23, 105, 168, 0.18);

    transition:
        transform 0.2s ease,
        box-shadow 0.2s ease,
        opacity 0.2s ease;
}

.add-cart-button:hover:not(:disabled) {
    transform: translateY(-2px);

    box-shadow:
        0 12px 27px rgba(23, 105, 168, 0.25);
}

.add-cart-button:disabled {
    cursor: wait;

    opacity: 0.72;

    transform: none;
}


/* =========================================================
   TOTAL
   ========================================================= */

.purchase-total {
    display: flex;
    align-items: center;
    justify-content: space-between;

    margin-top: 16px;
    padding: 14px 18px;

    border: 0;
    border-radius: 14px;

    background: linear-gradient(110deg, #eef8fe, #fdf2f8);

    color: #4a617d;

    font-size: 15px;
    font-weight: 700;
}

.purchase-total span {
    display: flex;
    align-items: center;

    gap: 6px;
}

.purchase-total span::before {
    content: '';

    width: 6px;
    height: 6px;

    border-radius: 50%;

    background: var(--blue-light);
}

.purchase-total strong {
    color: #1769a8;

    font-size: 22px;
    font-weight: 800;
}

.sold-out {
    display: flex;
    align-items: center;
    justify-content: center;

    gap: 8px;

    margin-top: 27px;
    padding: 18px;

    border: 1px solid #f0d5da;
    border-radius: 16px;

    background: #fff7f8;

    color: #c23c4c;

    font-size: 17px;
    font-weight: 800;
}


/* =========================================================
   FEATURES
   ========================================================= */

.product-features {
    display: grid;

    grid-template-columns: repeat(2, minmax(0, 1fr));

    gap: 16px;

    margin-top: 20px;
}

.feature {
    display: flex;
    align-items: center;

    gap: 14px;

    padding: 22px 18px 20px;

    border: 0;
    border-radius: 18px;

    background: #fff;
    --tone: linear-gradient(135deg, #52a9df, #1769a8);
    position: relative;
    overflow: hidden;
    box-shadow: 0 10px 25px rgba(18, 61, 114, 0.1);
}

.feature-icon {
    flex: 0 0 auto;

    width: 48px;
    height: 48px;

    display: flex;
    align-items: center;
    justify-content: center;

    border-radius: 15px;

    background: var(--tone);

    color: #fff;
    box-shadow: 0 10px 20px rgba(18, 61, 114, 0.2);
}

.feature div {
    display: flex;
    flex-direction: column;

    gap: 2px;
}

.feature strong {
    color: #123d72;

    font-size: 16px;
    font-weight: 800;
}

.feature div span {
    color: #5d7594;

    font-size: 14px;
    line-height: 1.4;
}


/* =========================================================
   DETAILS
   ========================================================= */

.product-details {
    padding: 0 0 80px;
    background: linear-gradient(115deg, #f5fbff 0%, #ffffff 52%, #fff6fb 100%);
}

.details-card {
    display: flex;
    align-items: center;
    justify-content: space-between;

    gap: 40px;

    padding: 48px 56px;

    border-radius: 24px;

    background: linear-gradient(110deg, #249edb 0%, #1769a8 28%, #6753b7 62%, #d94c9a 100%);

    color: #fff;
    position: relative;
    overflow: hidden;
    box-shadow: 0 16px 35px rgba(23, 43, 77, 0.15);
}

.details-card h2 {
    margin: 0;

    font-size: clamp(30px, 3.4vw, 44px);
    line-height: 1.1;
    letter-spacing: -1.2px;
    font-weight: 800;
}

.details-card p {
    max-width: 440px;

    margin: 0;

    color: rgba(255, 255, 255, 0.92);

    font-size: 17px;
    line-height: 1.6;
    position: relative;
    z-index: 1;
}


.feature:nth-child(2) {
    --tone: linear-gradient(135deg, #8d276f, #d94c9a);
}

.feature::before {
    position: absolute;
    top: 0;
    right: 0;
    left: 0;
    height: 5px;
    content: '';
    background: var(--tone);
}

.product-purchase::before {
    position: absolute;
    top: 0;
    right: 0;
    left: 0;
    height: 5px;
    content: '';
    background: var(--landing-gradient-logo);
}

.details-card::after {
    position: absolute;
    right: -100px;
    bottom: -180px;
    width: 420px;
    height: 420px;
    border-radius: 50%;
    content: '';
    background: rgba(255, 255, 255, 0.08);
    pointer-events: none;
}

.add-cart-button:focus-visible,
.quantity-control button:focus-visible {
    outline: 3px solid #249edb;
    outline-offset: 2px;
}

/* =========================================================
   RESPONSIVE
   ========================================================= */

@media (max-width: 900px) {
    .product-layout {
        grid-template-columns: 1fr;

        gap: 35px;
    }

    .product-image {
        max-width: 650px;

        margin: 0 auto;
    }

    .product-info {
        width: 100%;
        max-width: 700px;

        margin: 0 auto;
    }
}

@media (max-width: 600px) {
    .product-container {
        width: calc(100% - 28px);
    }

    .product-hero {
        padding: 28px 0 56px;
    }

    .product-back {
        margin-bottom: 22px;
    }

    .product-layout {
        gap: 27px;
    }

    .product-image {
        border-radius: 17px;
    }

    .product-image img {
        padding: 22px;
    }

    .product-info h1 {
        font-size: 40px;
        letter-spacing: -1.4px;
    }

    .product-price {
        font-size: 38px;
    }

    .product-year {
        margin-top: 9px;
    }

    .purchase-row {
        flex-direction: column;
    }

    .quantity-control {
        width: 100%;

        justify-content: space-between;
    }

    .add-cart-button {
        width: 100%;
    }

    .product-features {
        grid-template-columns: 1fr;
    }

    .details-card {
        align-items: flex-start;
        flex-direction: column;

        gap: 14px;

        padding: 36px 24px;
    }

    .details-card h2 {
        font-size: 30px;
    }

    .product-details {
        padding-bottom: 45px;
    }
}
</style>