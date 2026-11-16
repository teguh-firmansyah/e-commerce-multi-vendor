<script setup lang="ts">
import { Head, Link, useForm } from '@inertiajs/vue3';
import { computed } from 'vue';
import ProductController from '@/actions/App/Http/Controllers/Seller/ProductController';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { dashboard } from '@/routes/seller';
import { index } from '@/routes/seller/products';

interface OptionRow {
    name: string;
    value: string;
}

interface VariantRow {
    sku: string;
    name: string;
    options: OptionRow[];
    price: string | number;
    compare_at_price: string | number;
    weight_grams: string | number;
    stock: string | number;
    is_active: boolean;
}

defineProps<{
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

function newVariant(): VariantRow {
    return {
        sku: '',
        name: '',
        options: [{ name: '', value: '' }],
        price: '',
        compare_at_price: '',
        weight_grams: '',
        stock: 0,
        is_active: true,
    };
}

const form = useForm({
    category_id: '' as string | number,
    name: '',
    description: '',
    variants: [newVariant()] as VariantRow[],
});

const errors = computed(
    () => form.errors as Record<string, string | undefined>,
);

const fieldClass =
    'flex w-full rounded-md border border-input bg-transparent px-3 py-2 text-sm shadow-xs outline-none placeholder:text-muted-foreground focus-visible:border-ring focus-visible:ring-[3px] focus-visible:ring-ring/50';

function addVariant(): void {
    if (form.variants.length < 50) {
        form.variants.push(newVariant());
    }
}

function removeVariant(index: number): void {
    if (form.variants.length > 1) {
        form.variants.splice(index, 1);
    }
}

function addOption(variant: VariantRow): void {
    if (variant.options.length < 3) {
        variant.options.push({ name: '', value: '' });
    }
}

function removeOption(variant: VariantRow, index: number): void {
    variant.options.splice(index, 1);
}

function submit(): void {
    form.post(ProductController.store.url());
}
</script>

<template>
    <Head title="Tambah Produk" />

    <form
        class="mx-auto flex w-full max-w-4xl flex-col gap-6 p-4"
        @submit.prevent="submit"
    >
        <Heading
            title="Tambah Produk"
            description="Produk disimpan sebagai draf. Setelah lengkap, ajukan tinjauan agar bisa tayang."
        />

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
                <option value="" disabled>Pilih kategori</option>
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

        <div class="flex items-center justify-between">
            <h2 class="text-lg font-semibold">Varian</h2>
            <Button type="button" variant="outline" size="sm" @click="addVariant">
                Tambah Varian
            </Button>
        </div>
        <InputError :message="errors.variants" />

        <div
            v-for="(variant, index) in form.variants"
            :key="index"
            class="space-y-4 rounded-xl border p-4"
        >
            <div class="flex items-center justify-between">
                <span class="text-sm font-medium">Varian {{ index + 1 }}</span>
                <Button
                    v-if="form.variants.length > 1"
                    type="button"
                    variant="ghost"
                    size="sm"
                    @click="removeVariant(index)"
                >
                    Hapus
                </Button>
            </div>

            <div class="grid gap-4 sm:grid-cols-2">
                <div class="grid gap-2">
                    <Label :for="`sku-${index}`">SKU</Label>
                    <Input
                        :id="`sku-${index}`"
                        v-model="variant.sku"
                        maxlength="64"
                        placeholder="KAOS-HTM-L"
                        required
                    />
                    <InputError :message="errors[`variants.${index}.sku`]" />
                </div>

                <div class="grid gap-2">
                    <Label :for="`vname-${index}`">Nama varian</Label>
                    <Input
                        :id="`vname-${index}`"
                        v-model="variant.name"
                        maxlength="150"
                        placeholder="Hitam / L"
                        required
                    />
                    <InputError :message="errors[`variants.${index}.name`]" />
                </div>
            </div>

            <div class="grid gap-2">
                <Label>Opsi varian (opsional, maksimal 3)</Label>
                <div
                    v-for="(option, optionIndex) in variant.options"
                    :key="optionIndex"
                    class="flex items-start gap-2"
                >
                    <div class="grid flex-1 gap-1">
                        <Input
                            v-model="option.name"
                            maxlength="50"
                            placeholder="Nama opsi, mis. Warna"
                        />
                        <InputError
                            :message="
                                errors[
                                    `variants.${index}.options.${optionIndex}.name`
                                ]
                            "
                        />
                    </div>
                    <div class="grid flex-1 gap-1">
                        <Input
                            v-model="option.value"
                            maxlength="50"
                            placeholder="Nilai, mis. Hitam"
                        />
                        <InputError
                            :message="
                                errors[
                                    `variants.${index}.options.${optionIndex}.value`
                                ]
                            "
                        />
                    </div>
                    <Button
                        type="button"
                        variant="ghost"
                        size="sm"
                        @click="removeOption(variant, optionIndex)"
                    >
                        Hapus
                    </Button>
                </div>
                <div>
                    <Button
                        v-if="variant.options.length < 3"
                        type="button"
                        variant="outline"
                        size="sm"
                        @click="addOption(variant)"
                    >
                        Tambah Opsi
                    </Button>
                </div>
                <InputError :message="errors[`variants.${index}.options`]" />
            </div>

            <div class="grid gap-4 sm:grid-cols-4">
                <div class="grid gap-2">
                    <Label :for="`price-${index}`">Harga (Rp)</Label>
                    <Input
                        :id="`price-${index}`"
                        v-model="variant.price"
                        type="number"
                        min="100"
                        required
                    />
                    <InputError :message="errors[`variants.${index}.price`]" />
                </div>

                <div class="grid gap-2">
                    <Label :for="`compare-${index}`">Harga coret (Rp)</Label>
                    <Input
                        :id="`compare-${index}`"
                        v-model="variant.compare_at_price"
                        type="number"
                        min="0"
                    />
                    <InputError
                        :message="errors[`variants.${index}.compare_at_price`]"
                    />
                </div>

                <div class="grid gap-2">
                    <Label :for="`weight-${index}`">Berat (gram)</Label>
                    <Input
                        :id="`weight-${index}`"
                        v-model="variant.weight_grams"
                        type="number"
                        min="1"
                        required
                    />
                    <InputError
                        :message="errors[`variants.${index}.weight_grams`]"
                    />
                </div>

                <div class="grid gap-2">
                    <Label :for="`stock-${index}`">Stok awal</Label>
                    <Input
                        :id="`stock-${index}`"
                        v-model="variant.stock"
                        type="number"
                        min="0"
                        required
                    />
                    <InputError :message="errors[`variants.${index}.stock`]" />
                </div>
            </div>

            <div class="flex items-center gap-2">
                <input
                    :id="`active-${index}`"
                    v-model="variant.is_active"
                    type="checkbox"
                    class="size-4"
                />
                <Label :for="`active-${index}`">Varian aktif</Label>
            </div>
        </div>

        <div class="flex gap-2">
            <Button :disabled="form.processing">Simpan sebagai Draf</Button>
            <Button type="button" variant="outline" as-child>
                <Link :href="index()">Batal</Link>
            </Button>
        </div>
    </form>
</template>