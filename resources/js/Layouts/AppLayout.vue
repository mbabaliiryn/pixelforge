<script setup>
import { Link, usePage, router } from '@inertiajs/vue3';
import { Image, ShieldCheck, LogOut, Sparkles } from '@lucide/vue';
const page = usePage();
const user = page.props.auth?.user;
const isAdmin = page.props.auth?.isAdmin;
function logout() { router.post('/logout'); }
</script>

<template>
  <div class="app-shell">
    <aside class="sidebar">
      <Link href="/" class="brand"><span class="brand-mark"><Image :size="19" /></span><span>prompt<span class="brand-light">edit</span></span></Link>
      <div class="workspace-label">WORKSPACE</div>
      <Link href="/" class="nav-item active"><Sparkles :size="17" /> Generate</Link>
      <Link v-if="isAdmin" href="/admin/report" class="nav-item"><ShieldCheck :size="17" /> Operator report</Link>
      <div class="sidebar-spacer"></div>
      <div class="sidebar-note"><span class="online-dot"></span> Pixelforge connected <span class="secure-note">Keys secured</span></div>
      <div class="user-card"><div class="avatar">{{ user?.name?.slice(0, 1)?.toUpperCase() }}</div><div class="user-meta"><strong>{{ user?.name }}</strong><span>{{ user?.email }}</span></div><button class="icon-button" aria-label="Sign out" title="Sign out" @click="logout"><LogOut :size="16" /></button></div>
    </aside>
    <main class="main-content"><slot /></main>
  </div>
</template>
