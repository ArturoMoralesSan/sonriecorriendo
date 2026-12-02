<script setup lang="ts">
import { BadgePercent, Search, Ticket } from 'lucide-vue-next';
import { computed, ref } from 'vue';

import { formatDiscountAmount } from '@/lib/discountAmount';

const props = defineProps<{
    slug: string;
    amount?: number | null;
}>();

const amountLabel = computed(() => formatDiscountAmount(props.amount));

type Status = 'idle' | 'loading' | 'eligible' | 'not_eligible' | 'error';

const folio = ref('');
const fullName = ref('');
const status = ref<Status>('idle');
const message = ref('');
const url = ref<string | null>(null);

function getXsrfToken(): string {
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);

    return match ? decodeURIComponent(match[1]) : '';
}

async function check() {
    const payload = {
        folio: folio.value.trim(),
        full_name: fullName.value.trim(),
    };

    if (!payload.folio && !payload.full_name) {
        status.value = 'error';
        message.value = 'Ingresa tu número de folio o tu nombre completo.';

        return;
    }

    status.value = 'loading';
    url.value = null;

    try {
        const response = await fetch(
            `/carreras/${encodeURIComponent(props.slug)}/descuento`,
            {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': getXsrfToken(),
                },
                body: JSON.stringify(payload),
            },
        );

        if (response.status === 429) {
            status.value = 'error';
            message.value =
                'Demasiados intentos. Espera un minuto e inténtalo de nuevo.';

            return;
        }

        const data = await response.json();

        if (response.status === 422) {
            status.value = 'error';
            const errors = data?.errors ?? {};

            message.value =
                errors.folio?.[0] ??
                errors.full_name?.[0] ??
                'Revisa los datos ingresados.';

            return;
        }

        if (!response.ok) {
            throw new Error();
        }

        if (data.eligible && data.url) {
            status.value = 'eligible';
            url.value = data.url;
        } else {
            status.value = 'not_eligible';
        }
    } catch {
        status.value = 'error';
        message.value = 'No se pudo verificar. Inténtalo más tarde.';
    }
}
</script>

<template>
    <div class="discount-check">
        <div class="discount-check__icon">
            <BadgePercent :size="26" />
        </div>

        <div class="discount-check__body">
            <h3>¿Ya has participado?</h3>

            <p>
                Busca con tu número de folio, tu nombre completo
                (nombres y apellidos) o ambos, tal como aparecen en tu
                ficha de inscripción.
            </p>

            <form class="discount-check__form" @submit.prevent="check">
                <input
                    v-model="folio"
                    type="text"
                    inputmode="numeric"
                    maxlength="50"
                    autocomplete="off"
                    placeholder="Número de folio"
                    aria-label="Número de folio"
                    class="discount-check__input discount-check__input--folio"
                />

                <input
                    v-model="fullName"
                    type="text"
                    maxlength="255"
                    autocomplete="name"
                    placeholder="Nombre completo"
                    aria-label="Nombre completo"
                    class="discount-check__input"
                />

                <button
                    type="submit"
                    class="discount-check__button"
                    :disabled="status === 'loading'"
                >
                    <Search :size="16" />
                    {{ status === 'loading' ? 'Buscando...' : 'Verificar' }}
                </button>
            </form>

            <div
                v-if="status === 'eligible' && url"
                class="discount-check__result discount-check__result--ok"
            >
                <strong>
                    {{
                        amountLabel
                            ? `¡Felicidades! Tu inscripción queda en ${amountLabel}.`
                            : '¡Felicidades! Tienes descuento aprobado.'
                    }}
                </strong>

                <a
                    :href="url"
                    target="_blank"
                    rel="noopener noreferrer"
                    class="discount-check__button"
                >
                    <Ticket :size="16" />
                    Registrarme con descuento
                </a>
            </div>

            <div
                v-else-if="status === 'not_eligible'"
                class="discount-check__result"
            >
                No encontramos tus datos en la lista de participantes
                anteriores. Verifica que el folio o tu nombre completo
                sean los de tu ficha, o inscríbete con el precio normal.
            </div>

            <div
                v-else-if="status === 'error'"
                class="discount-check__result discount-check__result--error"
            >
                {{ message }}
            </div>
        </div>
    </div>
</template>

<style scoped>
.discount-check {
    display: flex;
    position: relative;
    gap: 24px;
    align-items: flex-start;
    max-width: 960px;
    margin: 0 auto;
    padding: 36px 32px;
    overflow: hidden;
    border-radius: 20px;
    background: #fff;
    box-shadow: 0 10px 25px rgba(18, 61, 114, 0.1);
}

.discount-check::before {
    position: absolute;
    top: 0;
    right: 0;
    left: 0;
    height: 5px;
    content: '';
    background: var(--landing-gradient-logo);
}

.discount-check__icon {
    display: grid;
    flex-shrink: 0;
    place-items: center;
    width: 72px;
    height: 72px;
    border-radius: 22px;
    background: linear-gradient(135deg, #52a9df, #1769a8);
    box-shadow: 0 12px 24px rgba(18, 61, 114, 0.22);
    color: #fff;
}

.discount-check__body {
    flex: 1;
    min-width: 0;
}

.discount-check__body h3 {
    margin: 0 0 6px;
    color: #123d72;
    font-size: 25px;
    font-weight: 800;
    letter-spacing: -0.5px;
}

.discount-check__body p {
    margin: 0 0 18px;
    color: #4a617d;
    font-size: 16px;
    line-height: 1.55;
}

.discount-check__body p.discount-check__amount {
    margin-bottom: 6px;
    color: #1769a8;
    font-size: 15px;
}

.discount-check__form {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
}

.discount-check__input {
    flex: 1 1 150px;
    min-width: 0;
    min-height: 52px;
    padding: 0 16px;
    border: 1px solid #c5d5e4;
    border-radius: 14px;
    font-size: 16px;
}

.discount-check__input--folio {
    flex: 0 1 190px;
}

.discount-check__button {
    display: inline-flex;
    gap: 7px;
    align-items: center;
    justify-content: center;
    min-height: 52px;
    padding: 0 22px;
    border: 0;
    border-radius: 14px;
    background: linear-gradient(135deg, #249edb, #1769a8);
    color: #fff;
    font-size: 16px;
    font-weight: 700;
    text-decoration: none;
    cursor: pointer;
}

.discount-check__button:disabled {
    opacity: 0.6;
    cursor: wait;
}

.discount-check__result {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    align-items: center;
    justify-content: space-between;
    margin-top: 14px;
    padding: 14px;
    border-radius: 12px;
    background: #f3f6f9;
    color: #3d4754;
    font-size: 14px;
}

.discount-check__result--ok {
    background: #eaf8ef;
    color: #1d6b3a;
}

.discount-check__result--error {
    background: #fdeeee;
    color: #a63a2f;
}

@media (max-width: 560px) {
    .discount-check {
        flex-direction: column;
        padding: 28px 20px;
    }

    .discount-check__body {
        width: 100%;
    }

    .discount-check__input {
        flex: 0 0 auto;
    }

    .discount-check__form > * {
        width: 100%;
    }
}
</style>
