<script setup lang="ts">
import { Head, Link } from '@inertiajs/vue3';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    formatRupiah,
    productStatusLabel,
    productStatusVariant,
} from '@/lib/format';
import { dashboard } from '@/routes/seller';
import { create, edit, index } from '@/routes/seller/products';

interface ProductRow {
    id: number;
    name: string;
    status: string;
    category: string;
    variants_count: number;
    min_price: number;
    stock_total: number;
    low_stock: boolean;
    updated_at: string | null;
}

interface ProductPage {
    data: ProductRow[];
    prev_page_url: string | null;
    next_page_url: string | null;
}

defineProps<{
    products: ProductPage;
    status: string | null;
    statuses: string[];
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
</script>

<template>
    <Head title="Produk" />

    <div class="flex h-full flex-1 flex-col gap-4 p-4">
        <div class="flex items-center justify-between">
            <h1 class="text-2xl font-semibold">Produk</h1>
            <Button as-child>
                <Link :href="create()">Tambah Produk</Link>
            </Button>
        </div>

        <div class="flex flex-wrap gap-2">
            <Button
                :variant="status === null ? 'default' : 'outline'"
                size="sm"
                as-child
            >
                <Link :href="index()">Semua</Link>
            </Button>
            <Button
                v-for="item in statuses"
                :key="item"
                :variant="item === status ? 'default' : 'outline'"
                size="sm"
                as-child
            >
                <Link :href="index({ query: { status: item } })">
                    {{ productStatusLabel[item] ?? item }}
                </Link>
            </Button>
        </div>

        <p
            v-if="products.data.length === 0"
            class="text-sm text-muted-foreground"
        >
            Belum ada produk.
        </p>

        <div v-else class="overflow-x-auto rounded-xl border">
            <table class="w-full text-left text-sm">
                <thead class="bg-muted/50 text-muted-foreground">
                    <tr>
                        <th class="px-4 py-3 font-medium">Produk</th>
                        <th class="px-4 py-3 font-medium">Kategori</th>
                        <th class="px-4 py-3 font-medium">Varian</th>
                        <th class="px-4 py-3 font-medium">Harga mulai</th>
                        <th class="px-4 py-3 font-medium">Stok tersedia</th>
                        <th class="px-4 py-3 font-medium">Status</th>
                        <th class="px-4 py-3 font-medium">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    <tr
                        v-for="product in products.data"
                        :key="product.id"
                        class="border-t"
                    >
                        <td class="px-4 py-3 font-medium">
                            {{ product.name }}
                        </td>
                        <td class="px-4 py-3">{{ product.category }}</td>
                        <td class="px-4 py-3">{{ product.variants_count }}</td>
                        <td class="px-4 py-3">
                            {{ formatRupiah(product.min_price) }}
                        </td>
                        <td class="px-4 py-3">
                            {{ product.stock_total }}
                            <Badge
                                v-if="product.low_stock"
                                variant="destructive"
                                class="ml-2"
                            >
                                Stok rendah
                            </Badge>
                        </td>
                        <td class="px-4 py-3">
                            <Badge
                                :variant="
                                    productStatusVariant[product.status] ??
                                    'outline'
                                "
                            >
                                {{
                                    productStatusLabel[product.status] ??
                                    product.status
                                }}
                            </Badge>
                        </td>
                        <td class="px-4 py-3">
                            <Button variant="outline" size="sm" as-child>
                                <Link :href="edit(product.id)">Ubah</Link>
                            </Button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="flex gap-2">
            <Button
                v-if="products.prev_page_url"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="products.prev_page_url">Sebelumnya</Link>
            </Button>
            <Button
                v-if="products.next_page_url"
                variant="outline"
                size="sm"
                as-child
            >
                <Link :href="products.next_page_url">Berikutnya</Link>
            </Button>
        </div>
    </div>
</template>