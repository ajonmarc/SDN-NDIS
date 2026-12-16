<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import SimpleTable from '@kikiloaw/simple-table';
import {
    Building2,
    CheckCircle2,
    ClipboardCheck,
    CreditCard,
    HandCoins,
    Phone,
    RotateCcw,
    ShieldCheck,
    Trash2,
    Users,
    XCircle,
} from '@lucide/vue';
import type { AcceptableValue } from 'reka-ui';
import { computed, ref } from 'vue';
import Heading from '@/components/Heading.vue';
import InputError from '@/components/InputError.vue';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import { Label } from '@/components/ui/label';
import {
    Select,
    SelectContent,
    SelectItem,
    SelectTrigger,
    SelectValue,
} from '@/components/ui/select';
import { Separator } from '@/components/ui/separator';
import { Spinner } from '@/components/ui/spinner';
import { Textarea } from '@/components/ui/textarea';
import { getSwal } from '@/lib/swal';

interface EvacuationRequestRow {
    id: number;
    reference_code: string;
    guest_name: string;
    guest_email: string;
    contact_number: string;
    evacuation_center_id: number;
    center_name: string;
    municipality_name: string;
    center_capacity: number;
    center_occupancy: number;
    center_available_slots: number;
    center_status: string;
    request_type: 'Free' | 'Paid';
    evacuee_count: number;
    check_in_date: string | null;
    special_needs: string | null;
    unit_fee: number;
    total_amount: number;
    payment_method: string | null;
    payment_reference: string | null;
    payment_proof: string | null;
    payment_status: string;
    status: string;
    admin_remarks: string | null;
    reviewer_name: string | null;
    reviewed_at: string | null;
    created_at: string;
}

interface RequestStats {
    total: number;
    pending: number;
    approved: number;
    free_count: number;
    paid_count: number;
    paid_verified_total: number;
}

withDefaults(
    defineProps<{
        stats?: RequestStats;
    }>(),
    {
        stats: () => ({
            total: 0,
            pending: 0,
            approved: 0,
            free_count: 0,
            paid_count: 0,
            paid_verified_total: 0,
        }),
    }
);

const statusFilter = ref('all');
const typeFilter = ref('all');
const tableRef = ref();
const reviewingItem = ref<EvacuationRequestRow | null>(null);
const deleting = ref(false);

const statusOptions = ['Pending', 'Approved', 'Rejected', 'Completed', 'Cancelled'];
const paymentStatusOptions = ['Unpaid', 'Pending Verification', 'Verified', 'Refunded'];

const fetchUrl = computed(() => {
    const params = new URLSearchParams();
    if (statusFilter.value !== 'all') {
        params.set('status', statusFilter.value);
    }
    if (typeFilter.value !== 'all') {
        params.set('request_type', typeFilter.value);
    }
    const qs = params.toString();
    return qs ? `/pdrrmo/evacuation-requests/data?${qs}` : '/pdrrmo/evacuation-requests/data';
});

const reviewForm = useForm({
    status: 'Approved',
    payment_status: 'Not Required',
    admin_remarks: '',
});

const columns = [
    {
        key: 'reference_code',
        label: 'Reference',
        sortable: true,
        width: '150px',
    },
    {
        key: 'guest_name',
        label: 'Guest / Evacuee',
        sortable: false,
    },
    {
        key: 'center_name',
        label: 'Evacuation Center',
        sortable: false,
    },
    {
        key: 'request_type',
        label: 'Type & Pax',
        sortable: true,
    },
    {
        key: 'total_amount',
        label: 'Payment',
        sortable: true,
    },
    {
        key: 'status',
        label: 'Status',
        sortable: true,
    },
    {
        key: 'actions',
        label: 'Actions',
        sortable: false,
        width: '130px',
    },
];

const formatCurrency = (amount: number) =>
    `₱${Number(amount || 0).toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;

const toFilterString = (val: AcceptableValue) => (val ? String(val) : 'all');

const resetFilters = () => {
    statusFilter.value = 'all';
    typeFilter.value = 'all';
};

const openReview = (row: EvacuationRequestRow) => {
    reviewingItem.value = row;
    reviewForm.clearErrors();
    reviewForm.status = row.status;
    reviewForm.payment_status = row.payment_status;
    reviewForm.admin_remarks = row.admin_remarks ?? '';
};

const closeReview = () => {
    reviewingItem.value = null;
};

const submitReview = (overrideStatus?: string) => {
    if (!reviewingItem.value) {
        return;
    }

    if (overrideStatus) {
        reviewForm.status = overrideStatus;
        if (
            overrideStatus === 'Approved' &&
            reviewingItem.value.request_type === 'Paid' &&
            reviewForm.payment_status === 'Pending Verification'
        ) {
            reviewForm.payment_status = 'Verified';
        }
    }

    reviewForm.put(`/pdrrmo/evacuation-requests/${reviewingItem.value.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            reviewingItem.value = null;
            tableRef.value?.clearCache('current');
        },
    });
};

const confirmDelete = async (row: EvacuationRequestRow) => {
    if (deleting.value) {
        return;
    }

    const Swal = await getSwal();
    const result = await Swal.fire({
        title: 'Delete shelter request?',
        html: `This will permanently delete request <strong>${row.reference_code}</strong> by <strong>${row.guest_name}</strong>.<br>If approved, its reserved slots will be returned to the center.`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Yes, delete request',
        cancelButtonText: 'Cancel',
        reverseButtons: true,
    });

    if (!result.isConfirmed) {
        return;
    }

    deleting.value = true;
    router.delete(`/pdrrmo/evacuation-requests/${row.id}`, {
        preserveScroll: true,
        onSuccess: () => {
            tableRef.value?.clearCache('current');
        },
        onFinish: () => {
            deleting.value = false;
        },
    });
};

const statusVariant = (status: string) => {
    switch (status) {
        case 'Approved':
            return 'default' as const;
        case 'Pending':
            return 'secondary' as const;
        case 'Rejected':
        case 'Cancelled':
            return 'destructive' as const;
        default:
            return 'outline' as const;
    }
};

const paymentStatusVariant = (status: string) => {
    switch (status) {
        case 'Verified':
            return 'default' as const;
        case 'Pending Verification':
            return 'secondary' as const;
        case 'Unpaid':
            return 'destructive' as const;
        default:
            return 'outline' as const;
    }
};

defineOptions({
    layout: {
        breadcrumbs: [
            {
                href: '/pdrrmo/evacuation-requests',
                title: 'Shelter Requests',
            },
        ],
    },
});
</script>

<template>
    <Head title="Evacuation Shelter Requests" />

    <div class="px-4 py-6 space-y-6">
        <!-- ==========================================================
             Page Header
        =========================================================== -->
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <Heading
                title="Evacuation Shelter Requests"
                description="Review, approve, or reject Guest requests for Free public shelters and Paid priority accommodations."
            />
        </div>

        <!-- ==========================================================
             KPI Cards
        =========================================================== -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card>
                <CardHeader class="pb-2">
                    <CardDescription>Total Shelter Requests</CardDescription>
                    <CardTitle class="text-2xl">{{ stats.total.toLocaleString() }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-xs text-muted-foreground">
                        {{ stats.free_count }} Free &bull; {{ stats.paid_count }} Paid
                    </p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="pb-2">
                    <CardDescription>Pending Review</CardDescription>
                    <CardTitle class="text-2xl text-amber-600">{{ stats.pending.toLocaleString() }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-xs text-muted-foreground">Requests awaiting PDRRMO action</p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="pb-2">
                    <CardDescription>Approved Reservations</CardDescription>
                    <CardTitle class="text-2xl text-primary">{{ stats.approved.toLocaleString() }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-xs text-muted-foreground">Active reserved shelter occupancy</p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="pb-2">
                    <CardDescription>Verified Paid Collections</CardDescription>
                    <CardTitle class="text-2xl">{{ formatCurrency(stats.paid_verified_total) }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-xs text-muted-foreground">Verified paid priority shelter fees</p>
                </CardContent>
            </Card>
        </div>

        <!-- ==========================================================
             Filter Controls
        =========================================================== -->
        <Card>
            <CardContent class="p-4">
                <div class="flex flex-wrap items-center gap-3">
                    <div class="w-48">
                        <Select
                            :model-value="typeFilter"
                            @update:model-value="(v) => (typeFilter = toFilterString(v))"
                        >
                            <SelectTrigger class="w-full">
                                <SelectValue placeholder="All Types" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All Types (Free &amp; Paid)</SelectItem>
                                <SelectItem value="Free">Free Shelter</SelectItem>
                                <SelectItem value="Paid">Paid Accommodation</SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <div class="w-48">
                        <Select
                            :model-value="statusFilter"
                            @update:model-value="(v) => (statusFilter = toFilterString(v))"
                        >
                            <SelectTrigger class="w-full">
                                <SelectValue placeholder="All Statuses" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem value="all">All Statuses</SelectItem>
                                <SelectItem v-for="s in statusOptions" :key="s" :value="s">
                                    {{ s }}
                                </SelectItem>
                            </SelectContent>
                        </Select>
                    </div>

                    <Button variant="ghost" size="sm" @click="resetFilters">
                        <RotateCcw class="mr-1.5 h-3.5 w-3.5" />
                        Reset Filters
                    </Button>
                </div>
            </CardContent>
        </Card>

        <!-- ==========================================================
             Server-side Data Table
        =========================================================== -->
        <div>
            <SimpleTable
                :key="fetchUrl"
                ref="tableRef"
                :fetch-url="fetchUrl"
                :columns="columns"
                searchable
            >
                <!-- Reference Code + Timestamp -->
                <template v-slot:[`cell-reference_code`]="{ row }">
                    <div>
                        <div class="font-mono text-xs font-semibold">{{ row.reference_code }}</div>
                        <div class="text-[11px] text-muted-foreground">{{ row.created_at }}</div>
                    </div>
                </template>

                <!-- Guest / Evacuee -->
                <template v-slot:[`cell-guest_name`]="{ row }">
                    <div>
                        <div class="font-medium">{{ row.guest_name }}</div>
                        <div class="text-xs text-muted-foreground">{{ row.contact_number }}</div>
                    </div>
                </template>

                <!-- Evacuation Center -->
                <template v-slot:[`cell-center_name`]="{ row }">
                    <div>
                        <div class="font-medium">{{ row.center_name }}</div>
                        <div class="text-xs text-muted-foreground">
                            {{ row.municipality_name }} &bull; {{ row.center_available_slots }} slots left
                        </div>
                    </div>
                </template>

                <!-- Type & Evacuee Count -->
                <template v-slot:[`cell-request_type`]="{ row }">
                    <div class="space-y-1">
                        <Badge :variant="row.request_type === 'Paid' ? 'default' : 'secondary'">
                            <HandCoins v-if="row.request_type === 'Paid'" class="mr-1 h-3 w-3" />
                            <ShieldCheck v-else class="mr-1 h-3 w-3" />
                            {{ row.request_type }}
                        </Badge>
                        <div class="text-xs text-muted-foreground">
                            {{ row.evacuee_count }} evacuee(s)
                        </div>
                    </div>
                </template>

                <!-- Payment Info -->
                <template v-slot:[`cell-total_amount`]="{ row }">
                    <div class="space-y-1">
                        <div class="text-sm font-semibold">
                            {{ row.request_type === 'Paid' ? formatCurrency(row.total_amount) : 'FREE' }}
                        </div>
                        <Badge :variant="paymentStatusVariant(row.payment_status)" class="text-[11px]">
                            {{ row.payment_status }}
                        </Badge>
                    </div>
                </template>

                <!-- Request Status -->
                <template v-slot:[`cell-status`]="{ row }">
                    <Badge :variant="statusVariant(row.status)">
                        {{ row.status }}
                    </Badge>
                </template>

                <!-- Actions -->
                <template v-slot:[`cell-actions`]="{ row }">
                    <div class="inline-flex items-center gap-2">
                        <Button
                            variant="outline"
                            size="sm"
                            title="Review & manage request"
                            @click="openReview(row)"
                        >
                            <ClipboardCheck class="mr-1 h-3.5 w-3.5" />
                            Review
                        </Button>

                        <Button
                            variant="destructive"
                            size="icon"
                            title="Delete request"
                            :disabled="deleting"
                            @click="confirmDelete(row)"
                        >
                            <Trash2 class="h-4 w-4" />
                        </Button>
                    </div>
                </template>
            </SimpleTable>
        </div>

        <!-- ==========================================================
             Review & Approval Modal
        =========================================================== -->
        <Dialog
            :open="!!reviewingItem"
            @update:open="
                (open) => {
                    if (!open) closeReview();
                }
            "
        >
            <DialogContent class="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
                <template v-if="reviewingItem">
                    <DialogHeader>
                        <div class="flex flex-wrap items-center gap-2 mb-1">
                            <Badge variant="outline" class="font-mono">
                                {{ reviewingItem.reference_code }}
                            </Badge>
                            <Badge :variant="reviewingItem.request_type === 'Paid' ? 'default' : 'secondary'">
                                {{ reviewingItem.request_type }} Shelter
                            </Badge>
                            <Badge :variant="statusVariant(reviewingItem.status)">
                                {{ reviewingItem.status }}
                            </Badge>
                        </div>
                        <DialogTitle>Review Shelter Request</DialogTitle>
                        <DialogDescription>
                            Verify guest details, payment proof (for Paid requests), and approve or update the request status.
                        </DialogDescription>
                    </DialogHeader>

                    <div class="space-y-4 py-2 text-sm">
                        <!-- Guest & Center Summary -->
                        <div class="grid grid-cols-1 gap-3 rounded-lg border bg-muted/30 p-3.5 text-xs sm:grid-cols-2">
                            <div class="space-y-1">
                                <span class="text-muted-foreground">Guest / Applicant</span>
                                <p class="font-semibold text-sm text-foreground">{{ reviewingItem.guest_name }}</p>
                                <p class="text-muted-foreground">{{ reviewingItem.guest_email }}</p>
                                <p class="flex items-center gap-1 font-medium">
                                    <Phone class="h-3 w-3 text-primary" />
                                    {{ reviewingItem.contact_number }}
                                </p>
                            </div>

                            <div class="space-y-1">
                                <span class="text-muted-foreground">Requested Center</span>
                                <p class="font-semibold text-sm text-foreground flex items-center gap-1">
                                    <Building2 class="h-3.5 w-3.5 text-primary" />
                                    {{ reviewingItem.center_name }}
                                </p>
                                <p class="text-muted-foreground">{{ reviewingItem.municipality_name }}</p>
                                <p class="font-medium text-primary">
                                    Capacity: {{ reviewingItem.center_occupancy }} / {{ reviewingItem.center_capacity }}
                                    ({{ reviewingItem.center_available_slots }} slots free)
                                </p>
                            </div>
                        </div>

                        <div class="grid grid-cols-2 gap-3 rounded-lg border p-3 text-xs sm:grid-cols-3">
                            <div>
                                <span class="text-muted-foreground">Evacuees Requested</span>
                                <p class="mt-0.5 font-semibold flex items-center gap-1">
                                    <Users class="h-3.5 w-3.5 text-primary" />
                                    {{ reviewingItem.evacuee_count }} person(s)
                                </p>
                            </div>
                            <div>
                                <span class="text-muted-foreground">Expected Arrival</span>
                                <p class="mt-0.5 font-semibold">{{ reviewingItem.check_in_date || 'Not specified' }}</p>
                            </div>
                            <div>
                                <span class="text-muted-foreground">Submitted</span>
                                <p class="mt-0.5 font-semibold">{{ reviewingItem.created_at }}</p>
                            </div>
                        </div>

                        <div v-if="reviewingItem.special_needs" class="space-y-1">
                            <span class="text-xs font-semibold text-muted-foreground uppercase">Special Needs / Notes</span>
                            <p class="rounded-md border bg-muted/20 p-2.5 text-xs">
                                {{ reviewingItem.special_needs }}
                            </p>
                        </div>

                        <!-- Paid Transaction Block -->
                        <div
                            v-if="reviewingItem.request_type === 'Paid'"
                            class="space-y-3 rounded-lg border border-primary/25 bg-primary/5 p-3.5 text-xs"
                        >
                            <div class="flex items-center justify-between">
                                <span class="font-semibold text-sm flex items-center gap-1.5">
                                    <CreditCard class="h-4 w-4 text-primary" />
                                    Payment Transaction Details
                                </span>
                                <span class="text-base font-bold text-primary">
                                    {{ formatCurrency(reviewingItem.total_amount) }}
                                </span>
                            </div>

                            <div class="grid grid-cols-2 gap-2 sm:grid-cols-3">
                                <div>
                                    <span class="text-muted-foreground">Method</span>
                                    <p class="font-semibold">{{ reviewingItem.payment_method || 'N/A' }}</p>
                                </div>
                                <div>
                                    <span class="text-muted-foreground">Reference No.</span>
                                    <p class="font-mono font-semibold">{{ reviewingItem.payment_reference || 'None provided' }}</p>
                                </div>
                                <div>
                                    <span class="text-muted-foreground">Rate</span>
                                    <p class="font-semibold">{{ formatCurrency(reviewingItem.unit_fee) }} / person</p>
                                </div>
                            </div>

                            <div v-if="reviewingItem.payment_proof">
                                <span class="text-muted-foreground block mb-1.5">Uploaded Proof of Payment (click to enlarge)</span>
                                <a :href="reviewingItem.payment_proof" target="_blank" rel="noopener">
                                    <img
                                        :src="reviewingItem.payment_proof"
                                        alt="Payment proof"
                                        class="max-h-56 w-full rounded-md border bg-background object-contain"
                                    />
                                </a>
                            </div>
                            <p v-else class="text-muted-foreground italic">
                                No receipt image uploaded (may be paying via Cash on arrival).
                            </p>
                        </div>

                        <Separator />

                        <!-- Officer Review Form -->
                        <form class="space-y-4" @submit.prevent="submitReview()">
                            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                                <div class="grid gap-2">
                                    <Label for="review_status">Request Status</Label>
                                    <Select
                                        :model-value="reviewForm.status"
                                        @update:model-value="(v) => (reviewForm.status = v ? String(v) : 'Pending')"
                                    >
                                        <SelectTrigger id="review_status" class="w-full">
                                            <SelectValue placeholder="Select status" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem v-for="s in statusOptions" :key="s" :value="s">
                                                {{ s }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError :message="reviewForm.errors.status" />
                                </div>

                                <div v-if="reviewingItem.request_type === 'Paid'" class="grid gap-2">
                                    <Label for="review_payment_status">Payment Verification Status</Label>
                                    <Select
                                        :model-value="reviewForm.payment_status"
                                        @update:model-value="(v) => (reviewForm.payment_status = v ? String(v) : 'Unpaid')"
                                    >
                                        <SelectTrigger id="review_payment_status" class="w-full">
                                            <SelectValue placeholder="Select payment status" />
                                        </SelectTrigger>
                                        <SelectContent>
                                            <SelectItem v-for="ps in paymentStatusOptions" :key="ps" :value="ps">
                                                {{ ps }}
                                            </SelectItem>
                                        </SelectContent>
                                    </Select>
                                    <InputError :message="reviewForm.errors.payment_status" />
                                </div>
                            </div>

                            <div class="grid gap-2">
                                <Label for="admin_remarks">PDRRMO Remarks / Instructions</Label>
                                <Textarea
                                    id="admin_remarks"
                                    v-model="reviewForm.admin_remarks"
                                    rows="3"
                                    placeholder="e.g. Room/zone assignment, check-in instructions, or reason for rejection..."
                                />
                                <InputError :message="reviewForm.errors.admin_remarks" />
                            </div>

                            <div class="flex flex-wrap items-center justify-between gap-2 pt-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <Button
                                        v-if="reviewingItem.status === 'Pending'"
                                        type="button"
                                        size="sm"
                                        :disabled="reviewForm.processing"
                                        @click="submitReview('Approved')"
                                    >
                                        <CheckCircle2 class="mr-1.5 h-4 w-4" />
                                        Quick Approve
                                    </Button>

                                    <Button
                                        v-if="reviewingItem.status === 'Pending'"
                                        type="button"
                                        variant="destructive"
                                        size="sm"
                                        :disabled="reviewForm.processing"
                                        @click="submitReview('Rejected')"
                                    >
                                        <XCircle class="mr-1.5 h-4 w-4" />
                                        Quick Reject
                                    </Button>

                                    <Button
                                        v-if="reviewingItem.status === 'Approved'"
                                        type="button"
                                        variant="secondary"
                                        size="sm"
                                        :disabled="reviewForm.processing"
                                        @click="submitReview('Completed')"
                                    >
                                        Mark Checked-Out / Completed
                                    </Button>
                                </div>

                                <div class="flex items-center gap-2">
                                    <Button
                                        type="button"
                                        variant="outline"
                                        :disabled="reviewForm.processing"
                                        @click="closeReview"
                                    >
                                        Close
                                    </Button>
                                    <Button type="submit" :disabled="reviewForm.processing">
                                        <Spinner v-if="reviewForm.processing" />
                                        Save Decision
                                    </Button>
                                </div>
                            </div>
                        </form>
                    </div>
                </template>
            </DialogContent>
        </Dialog>
    </div>
</template>
