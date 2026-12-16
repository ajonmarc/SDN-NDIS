<script setup lang="ts">
import { Head, router, useForm } from '@inertiajs/vue3';
import {
    Building2,
    CalendarClock,
    CheckCircle2,
    ClipboardList,
    CreditCard,
    Eye,
    HandCoins,
    Info,
    MapPin,
    Phone,
    Plus,
    Receipt,
    RotateCcw,
    Search,
    ShieldCheck,
    Upload,
    Users,
    XCircle,
} from '@lucide/vue';
import type { AcceptableValue } from 'reka-ui';
import { computed, onMounted, ref } from 'vue';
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
import { Input } from '@/components/ui/input';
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

interface EvacuationCenterOption {
    id: number;
    center_name: string;
    address: string;
    municipality_id: number;
    municipality_name: string;
    capacity: number;
    current_occupancy: number;
    available_slots: number;
    status: string;
    paid_rate: number;
}

interface EvacuationRequestItem {
    id: number;
    reference_code: string;
    evacuation_center_id: number;
    center_name: string;
    center_address: string;
    municipality_name: string;
    request_type: 'Free' | 'Paid';
    evacuee_count: number;
    contact_number: string;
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
    paid_total: number;
}

const props = withDefaults(
    defineProps<{
        evacuationCenters?: EvacuationCenterOption[];
        requests?: EvacuationRequestItem[];
        stats?: RequestStats;
        preselectedCenterId?: number | null;
        defaultContactNumber?: string;
    }>(),
    {
        evacuationCenters: () => [],
        requests: () => [],
        stats: () => ({
            total: 0,
            pending: 0,
            approved: 0,
            paid_total: 0,
        }),
        preselectedCenterId: null,
        defaultContactNumber: '',
    }
);

const searchQuery = ref('');
const statusFilter = ref('all');
const typeFilter = ref('all');
const requestDialogOpen = ref(false);
const viewingRequest = ref<EvacuationRequestItem | null>(null);
const proofPreview = ref<string | null>(null);
const cancellingId = ref<number | null>(null);

const paymentMethods = ['GCash', 'Maya', 'Bank Transfer', 'Cash'];
const statusOptions = ['Pending', 'Approved', 'Rejected', 'Completed', 'Cancelled'];

const form = useForm<{
    evacuation_center_id: string;
    request_type: 'Free' | 'Paid';
    evacuee_count: number;
    contact_number: string;
    check_in_date: string;
    special_needs: string;
    payment_method: string;
    payment_reference: string;
    payment_proof: File | null;
}>({
    evacuation_center_id: props.preselectedCenterId ? String(props.preselectedCenterId) : '',
    request_type: 'Free',
    evacuee_count: 1,
    contact_number: props.defaultContactNumber || '',
    check_in_date: '',
    special_needs: '',
    payment_method: 'GCash',
    payment_reference: '',
    payment_proof: null,
});

const openCenters = computed(() =>
    props.evacuationCenters.filter((c) => c.status === 'Open' && c.available_slots > 0)
);

const selectedCenter = computed(() =>
    props.evacuationCenters.find((c) => String(c.id) === form.evacuation_center_id) ?? null
);

const unitRate = computed(() => {
    if (!selectedCenter.value) {
        return 250;
    }
    return selectedCenter.value.paid_rate > 0 ? selectedCenter.value.paid_rate : 250;
});

const estimatedTotal = computed(() => {
    if (form.request_type !== 'Paid') {
        return 0;
    }
    const count = Math.max(Number(form.evacuee_count) || 0, 0);
    return unitRate.value * count;
});

const filteredRequests = computed(() => {
    const q = searchQuery.value.trim().toLowerCase();

    return props.requests.filter((item) => {
        if (statusFilter.value !== 'all' && item.status !== statusFilter.value) {
            return false;
        }
        if (typeFilter.value !== 'all' && item.request_type !== typeFilter.value) {
            return false;
        }
        if (!q) {
            return true;
        }
        return (
            item.reference_code.toLowerCase().includes(q) ||
            item.center_name.toLowerCase().includes(q) ||
            item.municipality_name.toLowerCase().includes(q) ||
            (item.payment_reference?.toLowerCase().includes(q) ?? false)
        );
    });
});

const formatCurrency = (amount: number) =>
    `₱${Number(amount || 0).toLocaleString('en-PH', {
        minimumFractionDigits: 2,
        maximumFractionDigits: 2,
    })}`;

const toFilterString = (val: AcceptableValue) => (val ? String(val) : 'all');

const resetFilters = () => {
    searchQuery.value = '';
    statusFilter.value = 'all';
    typeFilter.value = 'all';
};

const openNewRequestDialog = (centerId?: number) => {
    form.clearErrors();
    if (centerId) {
        form.evacuation_center_id = String(centerId);
    } else if (!form.evacuation_center_id && openCenters.value.length > 0) {
        form.evacuation_center_id = String(openCenters.value[0].id);
    }
    if (!form.contact_number && props.defaultContactNumber) {
        form.contact_number = props.defaultContactNumber;
    }
    requestDialogOpen.value = true;
};

const handleProofChange = (event: Event) => {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0] ?? null;
    form.payment_proof = file;
    proofPreview.value = file ? URL.createObjectURL(file) : null;
};

const submitRequest = () => {
    form.post('/guest/evacuation-requests', {
        forceFormData: true,
        preserveScroll: true,
        onSuccess: () => {
            requestDialogOpen.value = false;
            form.reset();
            form.contact_number = props.defaultContactNumber || '';
            form.payment_method = 'GCash';
            proofPreview.value = null;
        },
    });
};

const confirmCancel = async (item: EvacuationRequestItem) => {
    if (cancellingId.value !== null) {
        return;
    }

    const Swal = await getSwal();
    const result = await Swal.fire({
        title: 'Cancel shelter request?',
        html: `Are you sure you want to cancel request <strong>${item.reference_code}</strong> for <strong>${item.center_name}</strong>?`,
        icon: 'warning',
        showCancelButton: true,
        confirmButtonColor: '#dc2626',
        cancelButtonColor: '#64748b',
        confirmButtonText: 'Yes, cancel request',
        cancelButtonText: 'Keep request',
        reverseButtons: true,
    });

    if (!result.isConfirmed) {
        return;
    }

    cancellingId.value = item.id;
    router.patch(
        `/guest/evacuation-requests/${item.id}/cancel`,
        {},
        {
            preserveScroll: true,
            onSuccess: () => {
                if (viewingRequest.value?.id === item.id) {
                    viewingRequest.value = null;
                }
            },
            onFinish: () => {
                cancellingId.value = null;
            },
        }
    );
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

onMounted(() => {
    if (props.preselectedCenterId) {
        openNewRequestDialog(props.preselectedCenterId);
    }
});

defineOptions({
    layout: {
        breadcrumbs: [
            {
                href: '/guest/evacuation-requests',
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
             Header
        =========================================================== -->
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
            <Heading
                title="Evacuation Shelter Requests"
                description="Request slots at an evacuation center — choose Free standard public shelter or Paid priority accommodation."
            />

            <Button @click="openNewRequestDialog()">
                <Plus class="mr-2 h-4 w-4" />
                Request Evacuation Shelter
            </Button>
        </div>

        <!-- ==========================================================
             KPI Summary Cards
        =========================================================== -->
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <Card>
                <CardHeader class="pb-2">
                    <CardDescription>Total Requests</CardDescription>
                    <CardTitle class="text-2xl">{{ stats.total.toLocaleString() }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-xs text-muted-foreground">All submitted shelter transactions</p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="pb-2">
                    <CardDescription>Pending Approval</CardDescription>
                    <CardTitle class="text-2xl">{{ stats.pending.toLocaleString() }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-xs text-muted-foreground">Awaiting PDRRMO review</p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="pb-2">
                    <CardDescription>Approved Reservations</CardDescription>
                    <CardTitle class="text-2xl text-primary">{{ stats.approved.toLocaleString() }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-xs text-muted-foreground">Confirmed evacuation shelter slots</p>
                </CardContent>
            </Card>

            <Card>
                <CardHeader class="pb-2">
                    <CardDescription>Paid Accommodations</CardDescription>
                    <CardTitle class="text-2xl">{{ formatCurrency(stats.paid_total) }}</CardTitle>
                </CardHeader>
                <CardContent>
                    <p class="text-xs text-muted-foreground">Total active paid shelter bookings</p>
                </CardContent>
            </Card>
        </div>

        <!-- ==========================================================
             Search & Filter Bar
        =========================================================== -->
        <Card>
            <CardContent class="p-4">
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
                    <div class="relative lg:col-span-2">
                        <Search class="pointer-events-none absolute top-2.5 left-3 h-4 w-4 text-muted-foreground" />
                        <Input
                            v-model="searchQuery"
                            placeholder="Search reference code, evacuation center, or municipality..."
                            class="pl-9"
                        />
                    </div>

                    <Select
                        :model-value="typeFilter"
                        @update:model-value="(v) => (typeFilter = toFilterString(v))"
                    >
                        <SelectTrigger class="w-full">
                            <SelectValue placeholder="All Types (Free & Paid)" />
                        </SelectTrigger>
                        <SelectContent>
                            <SelectItem value="all">All Types (Free &amp; Paid)</SelectItem>
                            <SelectItem value="Free">Free Public Shelter</SelectItem>
                            <SelectItem value="Paid">Paid Accommodation</SelectItem>
                        </SelectContent>
                    </Select>

                    <div class="flex items-center gap-2">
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

                        <Button variant="ghost" size="icon" title="Reset filters" @click="resetFilters">
                            <RotateCcw class="h-4 w-4" />
                        </Button>
                    </div>
                </div>
            </CardContent>
        </Card>

        <!-- ==========================================================
             Requests List
        =========================================================== -->
        <div v-if="filteredRequests.length > 0" class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            <Card
                v-for="item in filteredRequests"
                :key="item.id"
                class="flex flex-col justify-between transition-shadow hover:shadow-md"
            >
                <CardHeader class="pb-3">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex flex-wrap items-center gap-2">
                            <Badge variant="outline" class="font-mono text-xs">
                                {{ item.reference_code }}
                            </Badge>
                            <Badge
                                :variant="item.request_type === 'Paid' ? 'default' : 'secondary'"
                            >
                                <HandCoins v-if="item.request_type === 'Paid'" class="mr-1 h-3 w-3" />
                                <ShieldCheck v-else class="mr-1 h-3 w-3" />
                                {{ item.request_type === 'Paid' ? 'Paid Priority' : 'Free Shelter' }}
                            </Badge>
                        </div>

                        <Badge :variant="statusVariant(item.status)">
                            {{ item.status }}
                        </Badge>
                    </div>

                    <CardTitle class="mt-2 text-lg flex items-center gap-2">
                        <Building2 class="h-4 w-4 shrink-0 text-primary" />
                        {{ item.center_name }}
                    </CardTitle>
                    <CardDescription class="flex items-center gap-1.5">
                        <MapPin class="h-3.5 w-3.5 shrink-0" />
                        <span>{{ item.municipality_name }} &mdash; {{ item.center_address }}</span>
                    </CardDescription>
                </CardHeader>

                <CardContent class="space-y-3">
                    <div class="grid grid-cols-2 gap-3 rounded-lg border bg-muted/30 p-3 text-xs sm:grid-cols-3">
                        <div>
                            <span class="text-muted-foreground">Evacuees</span>
                            <p class="mt-0.5 font-semibold text-foreground flex items-center gap-1">
                                <Users class="h-3.5 w-3.5 text-primary" />
                                {{ item.evacuee_count }} person(s)
                            </p>
                        </div>

                        <div>
                            <span class="text-muted-foreground">Total Fee</span>
                            <p class="mt-0.5 font-semibold text-foreground">
                                {{ item.request_type === 'Paid' ? formatCurrency(item.total_amount) : 'FREE (₱0.00)' }}
                            </p>
                        </div>

                        <div class="col-span-2 sm:col-span-1">
                            <span class="text-muted-foreground">Payment Status</span>
                            <div class="mt-0.5">
                                <Badge :variant="paymentStatusVariant(item.payment_status)" class="text-[11px]">
                                    {{ item.payment_status }}
                                </Badge>
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-muted-foreground">
                        <span class="flex items-center gap-1">
                            <CalendarClock class="h-3.5 w-3.5" />
                            Submitted: {{ item.created_at }}
                        </span>
                        <span v-if="item.payment_method" class="flex items-center gap-1">
                            <CreditCard class="h-3.5 w-3.5" />
                            {{ item.payment_method }}
                            <template v-if="item.payment_reference">
                                ({{ item.payment_reference }})
                            </template>
                        </span>
                    </div>

                    <div
                        v-if="item.admin_remarks"
                        class="rounded-md border border-primary/20 bg-primary/5 p-2.5 text-xs"
                    >
                        <span class="font-semibold text-foreground">PDRRMO Remarks:</span>
                        <p class="mt-0.5 text-muted-foreground">{{ item.admin_remarks }}</p>
                    </div>

                    <Separator />

                    <div class="flex items-center justify-end gap-2">
                        <Button
                            v-if="item.status === 'Pending' || item.status === 'Approved'"
                            variant="destructive"
                            size="sm"
                            :disabled="cancellingId === item.id"
                            @click="confirmCancel(item)"
                        >
                            <XCircle class="mr-1.5 h-3.5 w-3.5" />
                            Cancel Request
                        </Button>

                        <Button
                            variant="outline"
                            size="sm"
                            @click="viewingRequest = item"
                        >
                            <Eye class="mr-1.5 h-3.5 w-3.5" />
                            View Details
                        </Button>
                    </div>
                </CardContent>
            </Card>
        </div>

        <!-- Empty State -->
        <Card v-else>
            <CardContent class="py-12">
                <div class="flex flex-col items-center justify-center gap-3 text-center">
                    <ClipboardList class="h-9 w-9 text-muted-foreground" />
                    <div>
                        <p class="text-sm font-medium">No evacuation shelter requests yet</p>
                        <p class="text-xs text-muted-foreground">
                            Submit a Free or Paid evacuation shelter request to reserve slots for you and your family.
                        </p>
                    </div>
                    <Button size="sm" @click="openNewRequestDialog()">
                        <Plus class="mr-1.5 h-4 w-4" />
                        Request Evacuation Shelter
                    </Button>
                </div>
            </CardContent>
        </Card>

        <!-- ==========================================================
             New Shelter Request Modal
        =========================================================== -->
        <Dialog :open="requestDialogOpen" @update:open="(v) => (requestDialogOpen = v)">
            <DialogContent class="sm:max-w-2xl max-h-[90vh] overflow-y-auto">
                <DialogHeader>
                    <DialogTitle>Request Evacuation Shelter</DialogTitle>
                    <DialogDescription>
                        Choose an open evacuation center, enter the number of evacuees, and select Free public shelter or Paid priority accommodation.
                    </DialogDescription>
                </DialogHeader>

                <form class="space-y-5 pt-2" @submit.prevent="submitRequest">
                    <!-- Evacuation Center Selection -->
                    <div class="grid gap-2">
                        <Label for="evacuation_center_id">Evacuation Center</Label>
                        <Select
                            :model-value="form.evacuation_center_id"
                            @update:model-value="(v) => (form.evacuation_center_id = v ? String(v) : '')"
                        >
                            <SelectTrigger id="evacuation_center_id" class="w-full">
                                <SelectValue placeholder="Select an open evacuation center" />
                            </SelectTrigger>
                            <SelectContent>
                                <SelectItem
                                    v-for="center in openCenters"
                                    :key="center.id"
                                    :value="String(center.id)"
                                >
                                    {{ center.center_name }} ({{ center.municipality_name }}) &mdash; {{ center.available_slots }} slots left
                                </SelectItem>
                            </SelectContent>
                        </Select>
                        <InputError :message="form.errors.evacuation_center_id" />

                        <div
                            v-if="selectedCenter"
                            class="rounded-md border bg-muted/40 p-2.5 text-xs flex flex-wrap items-center justify-between gap-2"
                        >
                            <span>
                                <strong>{{ selectedCenter.municipality_name }}</strong> &bull; {{ selectedCenter.address }}
                            </span>
                            <span class="font-semibold text-primary">
                                {{ selectedCenter.available_slots.toLocaleString() }} / {{ selectedCenter.capacity.toLocaleString() }} slots available
                            </span>
                        </div>
                    </div>

                    <!-- Free vs Paid Selection Cards -->
                    <div class="grid gap-2">
                        <Label>Accommodation Type</Label>
                        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                            <button
                                type="button"
                                class="rounded-lg border-2 p-3.5 text-left transition-all"
                                :class="
                                    form.request_type === 'Free'
                                        ? 'border-primary bg-primary/5 ring-1 ring-primary/20'
                                        : 'border-border hover:border-muted-foreground/40'
                                "
                                @click="form.request_type = 'Free'"
                            >
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-sm flex items-center gap-1.5">
                                        <ShieldCheck class="h-4 w-4 text-primary" />
                                        Free Public Shelter
                                    </span>
                                    <Badge variant="secondary">₱0.00</Badge>
                                </div>
                                <p class="mt-1.5 text-xs text-muted-foreground">
                                    Standard LGU / PDRRMO public evacuation area at no cost.
                                </p>
                            </button>

                            <button
                                type="button"
                                class="rounded-lg border-2 p-3.5 text-left transition-all"
                                :class="
                                    form.request_type === 'Paid'
                                        ? 'border-primary bg-primary/5 ring-1 ring-primary/20'
                                        : 'border-border hover:border-muted-foreground/40'
                                "
                                @click="form.request_type = 'Paid'"
                            >
                                <div class="flex items-center justify-between">
                                    <span class="font-semibold text-sm flex items-center gap-1.5">
                                        <HandCoins class="h-4 w-4 text-primary" />
                                        Paid Priority Shelter
                                    </span>
                                    <Badge variant="default">{{ formatCurrency(unitRate) }} / person</Badge>
                                </div>
                                <p class="mt-1.5 text-xs text-muted-foreground">
                                    Private room / priority family quarters with dedicated amenities.
                                </p>
                            </button>
                        </div>
                        <InputError :message="form.errors.request_type" />
                    </div>

                    <!-- Evacuee Count, Contact, Expected Check-In -->
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                        <div class="grid gap-2">
                            <Label for="evacuee_count">Number of Evacuees</Label>
                            <Input
                                id="evacuee_count"
                                v-model.number="form.evacuee_count"
                                type="number"
                                min="1"
                                :max="selectedCenter ? selectedCenter.available_slots : 100"
                                required
                            />
                            <InputError :message="form.errors.evacuee_count" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="contact_number">Contact Number</Label>
                            <Input
                                id="contact_number"
                                v-model="form.contact_number"
                                type="text"
                                placeholder="09XX-XXX-XXXX"
                                required
                            />
                            <InputError :message="form.errors.contact_number" />
                        </div>

                        <div class="grid gap-2">
                            <Label for="check_in_date">Expected Arrival</Label>
                            <Input
                                id="check_in_date"
                                v-model="form.check_in_date"
                                type="datetime-local"
                            />
                            <InputError :message="form.errors.check_in_date" />
                        </div>
                    </div>

                    <!-- Conditional Paid Accommodation Details -->
                    <div
                        v-if="form.request_type === 'Paid'"
                        class="space-y-4 rounded-lg border border-primary/30 bg-primary/5 p-4"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <h4 class="text-sm font-semibold flex items-center gap-1.5">
                                    <Receipt class="h-4 w-4 text-primary" />
                                    Paid Shelter Transaction Summary
                                </h4>
                                <p class="text-xs text-muted-foreground">
                                    {{ formatCurrency(unitRate) }} &times; {{ form.evacuee_count || 0 }} evacuee(s)
                                </p>
                            </div>
                            <div class="text-right">
                                <span class="text-xs text-muted-foreground">Total Payable</span>
                                <p class="text-xl font-bold text-primary">
                                    {{ formatCurrency(estimatedTotal) }}
                                </p>
                            </div>
                        </div>

                        <Separator />

                        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <div class="grid gap-2">
                                <Label for="payment_method">Payment Method</Label>
                                <Select
                                    :model-value="form.payment_method"
                                    @update:model-value="(v) => (form.payment_method = v ? String(v) : 'Cash')"
                                >
                                    <SelectTrigger id="payment_method" class="w-full bg-background">
                                        <SelectValue placeholder="Select payment method" />
                                    </SelectTrigger>
                                    <SelectContent>
                                        <SelectItem
                                            v-for="method in paymentMethods"
                                            :key="method"
                                            :value="method"
                                        >
                                            {{ method }}
                                        </SelectItem>
                                    </SelectContent>
                                </Select>
                                <InputError :message="form.errors.payment_method" />
                            </div>

                            <div class="grid gap-2">
                                <Label for="payment_reference">
                                    Reference Number
                                    <span class="text-muted-foreground">(optional for Cash)</span>
                                </Label>
                                <Input
                                    id="payment_reference"
                                    v-model="form.payment_reference"
                                    class="bg-background"
                                    placeholder="e.g. GCASH-928374651"
                                />
                                <InputError :message="form.errors.payment_reference" />
                            </div>
                        </div>

                        <div class="grid gap-2">
                            <Label for="payment_proof" class="flex items-center gap-1.5">
                                <Upload class="h-3.5 w-3.5" />
                                Proof of Payment / Receipt Image
                                <span class="text-muted-foreground">(optional)</span>
                            </Label>
                            <Input
                                id="payment_proof"
                                type="file"
                                accept="image/jpeg,image/png,image/webp"
                                class="bg-background"
                                @change="handleProofChange"
                            />
                            <InputError :message="form.errors.payment_proof" />
                            <img
                                v-if="proofPreview"
                                :src="proofPreview"
                                alt="Payment proof preview"
                                class="mt-2 h-36 w-full rounded-md border object-contain bg-background"
                            />
                        </div>
                    </div>

                    <!-- Special Needs / Notes -->
                    <div class="grid gap-2">
                        <Label for="special_needs">
                            Special Needs / Family Notes
                            <span class="text-muted-foreground">(optional)</span>
                        </Label>
                        <Textarea
                            id="special_needs"
                            v-model="form.special_needs"
                            rows="3"
                            placeholder="e.g. Traveling with senior citizen, infant, PWD, or requiring medical assistance..."
                        />
                        <InputError :message="form.errors.special_needs" />
                    </div>

                    <div class="flex items-center justify-end gap-3 pt-2">
                        <Button
                            type="button"
                            variant="outline"
                            :disabled="form.processing"
                            @click="requestDialogOpen = false"
                        >
                            Cancel
                        </Button>
                        <Button
                            type="submit"
                            :disabled="form.processing || openCenters.length === 0"
                        >
                            <Spinner v-if="form.processing" />
                            Submit Shelter Request
                        </Button>
                    </div>
                </form>
            </DialogContent>
        </Dialog>

        <!-- ==========================================================
             View Request Details Modal
        =========================================================== -->
        <Dialog
            :open="!!viewingRequest"
            @update:open="
                (open) => {
                    if (!open) viewingRequest = null;
                }
            "
        >
            <DialogContent class="sm:max-w-xl max-h-[88vh] overflow-y-auto">
                <template v-if="viewingRequest">
                    <DialogHeader>
                        <div class="flex flex-wrap items-center gap-2 mb-1">
                            <Badge variant="outline" class="font-mono">
                                {{ viewingRequest.reference_code }}
                            </Badge>
                            <Badge :variant="viewingRequest.request_type === 'Paid' ? 'default' : 'secondary'">
                                {{ viewingRequest.request_type }}
                            </Badge>
                            <Badge :variant="statusVariant(viewingRequest.status)">
                                {{ viewingRequest.status }}
                            </Badge>
                        </div>
                        <DialogTitle>{{ viewingRequest.center_name }}</DialogTitle>
                        <DialogDescription>
                            {{ viewingRequest.municipality_name }} &mdash; {{ viewingRequest.center_address }}
                        </DialogDescription>
                    </DialogHeader>

                    <div class="space-y-4 py-2 text-sm">
                        <div class="grid grid-cols-2 gap-3 rounded-lg border bg-muted/30 p-3.5 text-xs">
                            <div>
                                <span class="text-muted-foreground">Evacuee Count</span>
                                <p class="mt-0.5 font-semibold">{{ viewingRequest.evacuee_count }} person(s)</p>
                            </div>
                            <div>
                                <span class="text-muted-foreground">Contact Number</span>
                                <p class="mt-0.5 font-semibold flex items-center gap-1">
                                    <Phone class="h-3 w-3" />
                                    {{ viewingRequest.contact_number }}
                                </p>
                            </div>
                            <div>
                                <span class="text-muted-foreground">Expected Arrival</span>
                                <p class="mt-0.5 font-semibold">{{ viewingRequest.check_in_date || 'Not specified' }}</p>
                            </div>
                            <div>
                                <span class="text-muted-foreground">Submitted On</span>
                                <p class="mt-0.5 font-semibold">{{ viewingRequest.created_at }}</p>
                            </div>
                        </div>

                        <div
                            v-if="viewingRequest.request_type === 'Paid'"
                            class="space-y-2 rounded-lg border p-3.5 text-xs"
                        >
                            <div class="flex items-center justify-between">
                                <span class="font-semibold text-sm">Payment Details</span>
                                <Badge :variant="paymentStatusVariant(viewingRequest.payment_status)">
                                    {{ viewingRequest.payment_status }}
                                </Badge>
                            </div>
                            <div class="grid grid-cols-2 gap-2 pt-1">
                                <div>
                                    <span class="text-muted-foreground">Rate per Person</span>
                                    <p class="font-semibold">{{ formatCurrency(viewingRequest.unit_fee) }}</p>
                                </div>
                                <div>
                                    <span class="text-muted-foreground">Total Amount</span>
                                    <p class="font-bold text-primary text-sm">
                                        {{ formatCurrency(viewingRequest.total_amount) }}
                                    </p>
                                </div>
                                <div>
                                    <span class="text-muted-foreground">Payment Method</span>
                                    <p class="font-semibold">{{ viewingRequest.payment_method || 'N/A' }}</p>
                                </div>
                                <div>
                                    <span class="text-muted-foreground">Reference No.</span>
                                    <p class="font-mono font-semibold">{{ viewingRequest.payment_reference || 'N/A' }}</p>
                                </div>
                            </div>
                            <div v-if="viewingRequest.payment_proof" class="pt-2">
                                <span class="text-muted-foreground block mb-1.5">Uploaded Receipt / Proof</span>
                                <a :href="viewingRequest.payment_proof" target="_blank" rel="noopener">
                                    <img
                                        :src="viewingRequest.payment_proof"
                                        alt="Payment proof"
                                        class="max-h-56 w-full rounded-md border object-contain bg-muted/20"
                                    />
                                </a>
                            </div>
                        </div>

                        <div v-if="viewingRequest.special_needs" class="space-y-1">
                            <span class="text-xs font-semibold text-muted-foreground uppercase">Special Needs / Notes</span>
                            <p class="rounded-md border bg-muted/20 p-3 text-xs leading-relaxed">
                                {{ viewingRequest.special_needs }}
                            </p>
                        </div>

                        <div
                            v-if="viewingRequest.admin_remarks || viewingRequest.reviewer_name"
                            class="rounded-md border border-primary/25 bg-primary/5 p-3 text-xs space-y-1"
                        >
                            <div class="flex items-center justify-between">
                                <span class="font-semibold flex items-center gap-1">
                                    <CheckCircle2 class="h-3.5 w-3.5 text-primary" />
                                    PDRRMO Review
                                </span>
                                <span v-if="viewingRequest.reviewed_at" class="text-muted-foreground">
                                    {{ viewingRequest.reviewed_at }}
                                </span>
                            </div>
                            <p v-if="viewingRequest.reviewer_name" class="text-muted-foreground">
                                Reviewed by: <strong class="text-foreground">{{ viewingRequest.reviewer_name }}</strong>
                            </p>
                            <p v-if="viewingRequest.admin_remarks" class="text-foreground">
                                {{ viewingRequest.admin_remarks }}
                            </p>
                        </div>
                    </div>
                </template>
            </DialogContent>
        </Dialog>
    </div>
</template>
