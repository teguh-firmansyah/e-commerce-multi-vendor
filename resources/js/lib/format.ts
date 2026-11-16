export function formatRupiah(value: number): string {
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(value);
}

export const productStatusLabel: Record<string, string> = {
    draft: 'Draf',
    pending_review: 'Menunggu tinjauan',
    active: 'Aktif',
    rejected: 'Ditolak',
    blocked: 'Diblokir',
    archived: 'Diarsipkan',
};

export const productStatusVariant: Record<
    string,
    'default' | 'secondary' | 'destructive' | 'outline'
> = {
    draft: 'outline',
    pending_review: 'secondary',
    active: 'default',
    rejected: 'destructive',
    blocked: 'destructive',
    archived: 'outline',
};