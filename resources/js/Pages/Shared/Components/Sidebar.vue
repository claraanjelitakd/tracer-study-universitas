<script setup>
/**
 * Komponen Sidebar terpadu untuk halaman Shared (Analitik, Data, Kuesioner).
 * Otomatis mendeteksi role aktif berdasarkan URL rute atau auth pengguna.
 */
import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import AdminSidebar from '@/components/AdminSidebar.vue';

// Props untuk menerima data pengguna, menu aktif, dan role opsional.
const props = defineProps({
    user: { type: Object, default: () => ({}) },
    activeMenu: { type: String, default: '' },
    role: { type: String, default: '' },
});

// Mengambil konteks halaman Inertia untuk membaca URL rute dan data autentikasi.
const page = usePage();

// Menentukan role aktif pengguna berdasarkan props, prefiks URL rute, atau data autentikasi.
const currentRole = computed(() => {
    if (props.role) return props.role;
    const path = page.url || '';
    if (path.startsWith('/prodi/') || path.startsWith('/prodi')) return 'admin_prodi';
    if (path.startsWith('/fakultas/') || path.startsWith('/fakultas')) return 'admin_fakultas';
    if (path.startsWith('/biro3/') || path.startsWith('/biro3')) return 'admin_biro3';
    return page.props.auth?.user?.role || props.user?.role || 'superadmin';
});
</script>

<template>
    <AdminSidebar :role="currentRole" :user="user" :active-menu="activeMenu" />
</template>
