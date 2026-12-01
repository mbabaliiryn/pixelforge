<script setup>
import { computed, onMounted, onUnmounted, ref } from 'vue';
import { router, useForm, usePage } from '@inertiajs/vue3';
import axios from 'axios';
import { ImagePlus, Sparkles, Clock3, Check, CircleAlert, LoaderCircle, ArrowUpRight, X, Plus, RefreshCw } from '@lucide/vue';
import AppLayout from '../Layouts/AppLayout.vue';

const props = defineProps({ generations: { type: Array, default: () => [] }, pricing: { type: Object, required: true } });
const page = usePage();
const activeTab = ref('all');
const form = useForm({ prompt: '', size: '1024x1024', quality: 'medium', reference_images: [] });
const urlsDraft = ref(['']);
const busyIds = ref(new Set());
let pollTimer;
const choices = [
  { size: '1024x1024', title: 'Square', detail: '1024 × 1024', ratio: 'square' },
  { size: '1536x1024', title: 'Landscape', detail: '1536 × 1024', ratio: 'wide' },
  { size: '1024x1536', title: 'Portrait', detail: '1024 × 1536', ratio: 'tall' },
];
const tabs = ['all', 'queued', 'processing', 'succeeded', 'failed'];
const filtered = computed(() => props.generations.filter((item) => activeTab.value === 'all' || item.status === activeTab.value));
const tokenRates = computed(() => props.pricing?.rates || {});
const estimateParts = computed(() => {
  const p = form.prompt.trim();
  if (!p) return null;
  const quality = form.quality;
  const size = form.size;
  const output = props.pricing.tokens.output[quality][size];
  const reasoning = props.pricing.tokens.reasoning[quality].max;
  const textEstimate = Math.ceil([...p].length / props.pricing.tokens.characters_per_text_token);
  const varianceBasisPoints = Math.round(Number(props.pricing.tokens.text_token_variance) * 10000);
  const textMax = Math.floor((textEstimate * (10000 + varianceBasisPoints) + 9999) / 10000);
  const nano = BigInt(textMax) * cents(tokenRates.value.input_text_tokens) * 10n
    + BigInt(form.reference_images.filter(Boolean).length * props.pricing.tokens.per_reference_image) * cents(tokenRates.value.input_image_tokens) * 10n
    + BigInt(output) * cents(tokenRates.value.output_tokens) * 10n
    + BigInt(reasoning) * cents(tokenRates.value.reasoning_tokens) * 10n;
  return { provider: money(nano), charge: money((nano * 125n + 50n) / 100n) };
});
function cents(rate) {
  const [whole, fraction = ''] = String(rate ?? '0').split('.');
  return BigInt(whole || '0') * 100n + BigInt((fraction + '00').slice(0, 2));
}
function money(nano) { return '$' + (nano / 1000000000n).toString() + '.' + (nano % 1000000000n).toString().padStart(9, '0'); }
function addReference() { if (urlsDraft.value.length < 4) urlsDraft.value.push(''); }
function removeReference(index) { urlsDraft.value.splice(index, 1); syncRefs(); }
function syncRefs() { form.reference_images = urlsDraft.value.map((url) => url.trim()).filter(Boolean); }
function submit() { syncRefs(); form.post('/generations', { preserveScroll: true, onSuccess: () => { form.reset('prompt'); urlsDraft.value = ['']; router.reload({ only: ['generations'] }); } }); }
function refreshGeneration(id) {
  if (busyIds.value.has(id)) return;
  busyIds.value.add(id);
  axios.get(`/generations/${id}/refresh`).then(({ data }) => {
    const index = props.generations.findIndex((item) => item.id === data.id);
    if (index >= 0) props.generations[index] = data;
  }).finally(() => busyIds.value.delete(id));
}
function refreshActive() {
  props.generations.filter((item) => ['queued', 'processing'].includes(item.status)).forEach((item) => refreshGeneration(item.id));
}
onMounted(() => { refreshActive(); pollTimer = window.setInterval(refreshActive, 7000); });
onUnmounted(() => window.clearInterval(pollTimer));
const flashMessage = computed(() => page.props.flash?.success || page.props.flash?.warning);
function statusLabel(status) { return ({ queued: 'Queued', processing: 'Rendering', succeeded: 'Ready', failed: 'Failed' })[status] || status; }
function formatDate(date) { return new Intl.DateTimeFormat(undefined, { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' }).format(new Date(date)); }
</script>

<template>
  <AppLayout>
    <div class="content-wrap">
      <header class="page-heading"><div><p class="eyebrow">IMAGE STUDIO <span class="eyebrow-line"></span> PIXELFORGE</p><h1>Make something <span>remarkable.</span></h1><p class="lede">Turn an idea into an image. Your final cost is calculated from the exact tokens used.</p></div><div class="heading-chip"><span class="live-pulse"></span> Generation engine live</div></header>
      <div v-if="flashMessage" class="flash-message" role="status"><Check :size="16" /> {{ flashMessage }}</div>
      <div v-if="Object.keys(form.errors).length" class="error-banner" role="alert"><CircleAlert :size="17"/><span>{{ form.errors.prompt || Object.values(form.errors)[0] }}</span></div>
      <section class="studio-grid">
        <form class="panel compose-panel" @submit.prevent="submit">
          <div class="panel-heading"><div><div class="panel-kicker">01 — THE IDEA</div><h2>Describe your image</h2></div><span class="soft-badge">{{ [...form.prompt].length }}/4,000</span></div>
          <label class="sr-only" for="prompt">Image prompt</label>
          <textarea id="prompt" v-model="form.prompt" maxlength="4000" placeholder="A quiet coastal town at blue hour, reflected in still water. A few warm windows glow beneath a deep indigo sky..." class="prompt-input" required></textarea>
          <div class="prompt-hint"><Sparkles :size="14"/> Be specific about mood, light, materials, and composition.</div>
          <div class="section-divider"></div>
          <div class="option-grid">
            <fieldset class="option-field"><legend>Canvas</legend><div class="size-options"><button v-for="item in choices" :key="item.size" type="button" :class="['size-option', { selected: form.size === item.size }]" @click="form.size = item.size"><span :class="['aspect-icon', item.ratio]"></span><span><strong>{{ item.title }}</strong><small>{{ item.detail }}</small></span><Check v-if="form.size === item.size" :size="15" class="selected-check"/></button></div></fieldset>
            <fieldset class="option-field"><legend>Quality</legend><div class="quality-options"><button v-for="item in ['low','medium','high']" :key="item" type="button" :class="['quality-option', { selected: form.quality === item }]" @click="form.quality = item"><span class="quality-indicator"></span>{{ item }}</button></div><p class="field-caption">Higher quality uses more image tokens.</p></fieldset>
          </div>
          <div class="section-divider"></div>
          <div class="reference-heading"><div><label>Reference images <span>Optional</span></label><p>Add up to 4 public image URLs to guide the style.</p></div><button v-if="urlsDraft.length < 4" type="button" class="small-action" @click="addReference"><Plus :size="14"/> Add URL</button></div>
          <div v-for="(_, index) in urlsDraft" :key="index" class="url-row"><ImagePlus :size="16"/><input v-model="urlsDraft[index]" type="url" :aria-label="`Reference image URL ${index + 1}`" placeholder="https://example.com/reference.png" @input="syncRefs"><button v-if="urlsDraft.length > 1" type="button" class="remove-url" :aria-label="`Remove reference URL ${index + 1}`" @click="removeReference(index)"><X :size="15"/></button></div>
          <div class="submit-row"><button type="submit" class="generate-button" :disabled="form.processing || !form.prompt.trim()"><span v-if="form.processing" class="spin"><LoaderCircle :size="17"/></span><Sparkles v-else :size="17"/> {{ form.processing ? 'Sending to Pixelforge…' : 'Generate image' }} <ArrowUpRight v-if="!form.processing" :size="16" class="button-arrow"/></button><div class="cost-preview"><span>MAX ESTIMATED TOTAL</span><strong>{{ estimateParts?.charge || '$0.000000000' }}</strong><small>Provider cost + 25% · actual cost may be lower</small></div></div>
        </form>
        <aside class="aside-column"><div class="panel estimate-panel"><div class="panel-kicker">COST, MADE CLEAR</div><div class="estimate-icon"><Sparkles :size="19"/></div><h3>Transparent by design.</h3><p>We show a conservative maximum before you generate. Your final charge uses Pixelforge&apos;s exact token counts, plus a 25% service margin.</p><div class="cost-equation"><div><span>Provider estimate</span><strong>{{ estimateParts?.provider || '$0.000000000' }}</strong></div><span class="equation-plus">+</span><div><span>Service margin</span><strong>25%</strong></div></div><div class="estimate-footnote"><Check :size="14"/> Failed generations are always free</div></div>
          <div class="tip-card"><div class="tip-top"><span class="tip-label">QUICK TIP</span><span class="tip-spark">✦</span></div><p>Describe the lighting and framing you want. “Soft morning light, wide shot” is a great start.</p><span class="tip-accent"></span></div>
          <div class="rate-card"><span class="rate-label">PIXELFORGE STATUS</span><div class="rate-status"><span class="online-dot"></span><strong>All systems operational</strong></div><small>Rates are fetched live from the provider.</small></div>
        </aside>
      </section>
      <section class="history-section"><div class="history-heading"><div><p class="eyebrow">YOUR CREATIONS</p><h2>Generation history <span class="count-badge">{{ generations.length }}</span></h2></div><button class="refresh-button" type="button" @click="router.reload({ only: ['generations'] })"><RefreshCw :size="15"/> Refresh</button></div>
        <div class="history-tabs" role="tablist" aria-label="Filter generations"><button v-for="tab in tabs" :key="tab" type="button" role="tab" :aria-selected="activeTab === tab" :class="{ active: activeTab === tab }" @click="activeTab = tab">{{ tab[0].toUpperCase() + tab.slice(1) }}<span v-if="tab === 'all'">{{ generations.length }}</span></button></div>
        <div v-if="filtered.length" class="generation-grid"><article v-for="item in filtered" :key="item.id" class="generation-card"><div class="generation-image" :class="{ 'image-empty': !item.image_url }"><img v-if="item.image_url" :src="item.image_url" :alt="`Generated image: ${item.prompt}`" loading="lazy"><div v-else class="image-placeholder"><span v-if="item.status === 'failed'" class="failed-icon"><CircleAlert :size="22"/></span><span v-else class="placeholder-spinner"><LoaderCircle :size="23"/></span><strong>{{ item.status === 'failed' ? 'Generation failed' : 'Creating your image' }}</strong><small>{{ item.status === 'failed' ? (item.error?.message || 'No charge was made.') : item.submission_retries >= 2 && !item.provider_id ? 'Waiting for a signed update; duplicate submissions have stopped.' : 'This usually takes a few seconds.' }}</small></div><span :class="['status-pill', `status-${item.status}`]"><span class="status-dot"></span>{{ statusLabel(item.status) }}</span></div><div class="generation-details"><p class="generation-prompt">{{ item.prompt }}</p><div class="generation-meta"><span>{{ item.size }} · {{ item.quality }}</span><span>{{ formatDate(item.created_at) }}</span></div><div class="generation-cost"><span>{{ item.status === 'succeeded' ? 'Actual charge' : item.status === 'failed' ? 'Charge' : 'Estimated max' }}</span><strong>{{ item.status === 'succeeded' || item.status === 'failed' ? `$${item.charged_usd}` : `$${item.estimated_charge_usd}` }}</strong></div></div></article></div>
        <div v-else class="empty-history"><div class="empty-icon"><Clock3 :size="22"/></div><h3>{{ activeTab === 'all' ? 'Your first image starts here' : `No ${activeTab} images` }}</h3><p>{{ activeTab === 'all' ? 'Write a prompt above and your creations will appear here.' : 'Try another filter to see your generations.' }}</p></div>
      </section>
      <footer class="page-footer"><span>PromptEdit Studio</span><span>Costs in USD · Provider rates updated live</span></footer>
    </div>
  </AppLayout>
</template>
