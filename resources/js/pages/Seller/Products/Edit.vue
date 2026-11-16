<script setup lang="ts">
import { Form, Head, Link, router, useForm, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProductController from '@/actions/App/Http/Controllers/Seller/ProductController';
import ProductStockController from '@/actions/App/Http/Controllers/Seller/ProductStockController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { productStatusLabel, productStatusVariant } from '@/lib/format';
import { dashboard } from '@/routes/seller';
import { index } from '@/routes/seller/products';

interface VariantData {
    id: number;
    sku: string;
    name: string;
    options: Record<string, string>;
    price: number;
    compare_at_price: number | null;
    weight_grams: number;
    is_active: boolean;
    on_hand: number;
    reserved: number;
    available: number;
}

interface VariantForm {
    id: number;
    name: string;
    price: string | number;
    compare_at_price: string | number | null;
    weight_grams: string | number;
    is_active: boolean;
}

const props = defineProps<{
    product: {
        id: number;
        name: string;
        description: string | null;
        category_id: number;
        status: string;
        status_reason: string | null;
    };
    variants: VariantData[];
    categories: { id: number; label: string }[];
}>();

defineOptions({
    layout: {
        breadcrumbs: [
            {
                title: 'Dashboard Toko',
                href: dashboard(),
            },
            {
                title: 'Produk',
                href: index(),
            },
        ],
    },
});

const page = usePage();

const sharedErrors = computed(
    () =>
        ((page.props as Record<string, unknown>).errors ?? {}) as Record<
            string,
            string | undefined
        >,
);

const form = useForm({
    category_id: props.product.category_id as string | number,
    name: props.product.name,
    description: props.product.description ?? '',
    variants: props.variants.map(
        (variant): VariantForm => ({
            id: variant.id,
            name: variant.name,
            price: variant.price,
            compare_at_price: variant.compare_at_price,
            weight_grams: variant.weight_grams,
            is_active: variant.is_active,
        }),
    ),
});

const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const fieldClass =
    'flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

const statusActions = computed(() => {
    switch (props.product.status) {
        case 'draft':
            return [
                { label: 'Ajukan Tinjauan', status: 'pending_review' },
                { label: 'Arsipkan', status: 'archived', confirm: true },
            ];
        case 'pending_review':
            return [{ label: 'Tarik ke Draf', status: 'draft' }];
        case 'rejected':
            return [
                { label: 'Ajukan Ulang', status: 'pending_review' },
                { label: 'Jadikan Draf', status: 'draft' },
            ];
        case 'active':
            return [{ label: 'Arsipkan', status: 'archived', confirm: true }];
        case 'archived':
            return [{ label: 'Kembalikan ke Draf', status: 'draft' }];
        default:
            return [];
    }
});

function changeStatus(status: string, confirm = false): void {
    if (
        confirm &&
        !window.confirm(
            'Arsipkan produk ini? Produk tidak akan tampil di katalog.',
        )
    ) {
        return;
    }

    router.post(
        ProductController.status.url(props.product.id),
        { status },
        { preserveScroll: true },
    );
}

function submit(): void {
    form.patch(ProductController.update.url(props.product.id), {
        preserveScroll: true,
    });
}
</script>

<template>
    <Head :title="`Ubah ${product.name}`" />

    <div class="mx-auto flex w-full max-w-5xl flex-col gap-8 p-4">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <Heading
                title="Ubah Produk"
                description="Perubahan nama, deskripsi, atau kategori pada produk aktif akan diajukan ulang untuk ditinjau admin."
            />
            <div class="flex flex-col items-end gap-2">
                <Badge
                    :variant="productStatusVariant[product.status] ?? 'outline'"
                >
                    {{ productStatusLabel[product.status] ?? product.status }}
                </Badge>
                <div class="flex flex-wrap justify-end gap-2">
                    <Button
                        v-for="action in statusActions"
                        :key="action.status"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="changeStatus(action.status, action.confirm)"
                    >
                        {{ action.label }}
                    </Button>
                </div>
                <InputError :message="sharedErrors.status" />
                <InputError :message="sharedErrors.reason" />
            </div>
        </div>

        <p
            v-if="product.status_reason"
            class="rounded-lg border p-3 text-sm text-muted-foreground"
        >
            Catatan admin: {{ product.status_reason }}
        </p>

        <form class="flex flex-col gap-6" @submit.prevent="submit">
            <div class="grid gap-2">
                <Label for="name">Nama produk</Label>
                <Input id="name" v-model="form.name" maxlength="150" required />
                <InputError :message="errors.name" />
            </div>

            <div class="grid gap-2">
                <Label for="category_id">Kategori</Label>
                <select
                    id="category_id"
                    v-model="form.category_id"
                    :class="[fieldClass, 'h-9']"
                    required
                >
                    <option
                        v-for="category in categories"
                        :key="category.id"
                        :value="category.id"
                    >
                        {{ category.label }}
                    </option>
                </select>
                <InputError :message="errors.category_id" />
            </div>

            <div class="grid gap-2">
                <Label for="description">Deskripsi</Label>
                <textarea
                    id="description"
                    v-model="form.description"
                    maxlength="5000"
                    :class="[fieldClass, 'min-h-28']"
                />
                <InputError :message="errors.description" />
            </div>

            <h2 class="text-lg font-semibold">Varian</h2>
            <InputError :message="errors.variants" />

            <div
                v-for="(row, index) in form.variants"
                :key="row.id"
                class="space-y-4 rounded-xl border p-4"
            >
                <div class="flex flex-wrap items-center gap-2 text-sm">
                    <span class="font-mono font-medium">
                        {{ variants[index].sku }}
                    </span>
                    <Badge
                        v-for="(value, name) in variants[index].options"
                        :key="name"
                        variant="outline"
                    >
                        {{ name }}: {{ value }}
                    </Badge>
                </div>

                <div class="grid gap-4 sm:grid-cols-4">
                    <div class="grid gap-2 sm:col-span-2">
                        <Label :for="`vname-${row.id}`">Nama varian</Label>
                        <Input
                            :id="`vname-${row.id}`"
                            v-model="row.name"
                            maxlength="150"
                            required
                        />
                        <InputError
                            :message="errors[`variants.${index}.name`]"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label :for="`price-${row.id}`">Harga (Rp)</Label>
                        <Input
                            :id="`price-${row.id}`"
                            v-model="row.price"
                            type="number"
                            min="100"
                            required
                        />
                        <InputError
                            :message="errors[`variants.${index}.price`]"
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label :for="`compare-${row.id}`">
                            Harga coret (Rp)
                        </Label>
                        <Input
                            :id="`compare-${row.id}`"
                            v-model="row.compare_at_price"
                            type="number"
                            min="0"
                        />
                        <InputError
                            :message="
                                errors[`variants.${index}.compare_at_price`]
                            "
                        />
                    </div>

                    <div class="grid gap-2">
                        <Label :for="`weight-${row.id}`">Berat (gram)</Label>
                        <Input
                            :id="`weight-${row.id}`"
                            v-model="row.weight_grams"
                            type="number"
                            min="1"
                            required
                        />
                        <InputError
                            :message="errors[`variants.${index}.weight_grams`]"
                        />
                    </div>

                    <div class="flex items-end gap-2 pb-2">
                        <input
                            :id="`active-${row.id}`"
                            v-model="row.is_active"
                            type="checkbox"
                            class="size-4"
                        />
                        <Label :for="`active-${row.id}`">Varian aktif</Label>
                    </div>
                </div>
                <InputError :message="errors[`variants.${index}.id`]" />
            </div>

            <div class="flex gap-2">
                <Button :disabled="form.processing">Simpan Perubahan</Button>
                <Button type="button" variant="outline" as-child>
                    <Link :href="index()">Kembali</Link>
                </Button>
            </div>
        </form>

        <section class="space-y-4">
            <h2 class="text-lg font-semibold">Stok</h2>

            <div
                v-for="variant in variants"
                :key="variant.id"
                class="space-y-3 rounded-xl border p-4"
            >
                <div class="flex flex-wrap items-center gap-4 text-sm">
                    <span class="font-mono font-medium">{{ variant.sku }}</span>
                    <span>Fisik: {{ variant.on_hand }}</span>
                    <span>Dipesan: {{ variant.reserved }}</span>
                    <span class="font-medium">
                        Tersedia: {{ variant.available }}
                    </span>
                </div>

                <Form
                    v-bind="
                        ProductStockController.store.form({
                            product: product.id,
                            variant: variant.id,
                        })
                    "
                    class="flex flex-wrap items-start gap-2"
                    reset-on-success
                    v-slot="{ errors: stockErrors, processing }"
                >
                    <select
                        name="type"
                        :class="[fieldClass, 'h-9 w-44']"
                        aria-label="Jenis perubahan stok"
                    >
                        <option value="restock">Stok masuk</option>
                        <option value="adjustment">Koreksi (+/-)</option>
                    </select>
                    <div class="grid gap-1">
                        <Input
                            name="quantity"
                            type="number"
                            placeholder="Jumlah"
                            class="w-32"
                            required
                        />
                        <InputError :message="stockErrors.quantity" />
                    </div>
                    <Input
                        name="note"
                        maxlength="255"
                        placeholder="Catatan (opsional)"
                        class="w-64"
                    />
                    <Button type="submit" size="sm" :disabled="processing">
                        Simpan Stok
                    </Button>
                </Form>
            </div>
        </section>
    </div>
</template>