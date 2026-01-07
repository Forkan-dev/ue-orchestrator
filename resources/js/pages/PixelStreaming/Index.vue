<script setup lang="ts">
import { ref, onMounted, onUnmounted } from 'vue';
import { router } from '@inertiajs/vue3';
import axios from 'axios';

interface Instance {
  id: number;
  status: string;
  streamingUrl: string;
  port: number;
}

interface Props {
  activeInstance: Instance | null;
}

const props = defineProps<Props>();

const instance = ref<Instance | null>(props.activeInstance);
const isLoading = ref(false);
const error = ref<string | null>(null);
let heartbeatInterval: number | null = null;

const startInstance = async () => {
  isLoading.value = true;
  error.value = null;

  try {
    const response = await axios.post('/pixel-streaming/start');

    if (response.data.success) {
      instance.value = response.data.instance;
      startHeartbeat();
    } else {
      error.value = response.data.message || 'Failed to start instance';
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'An error occurred while starting the instance';
  } finally {
    isLoading.value = false;
  }
};

const stopInstance = async () => {
  isLoading.value = true;
  error.value = null;

  try {
    const response = await axios.post('/pixel-streaming/stop');

    if (response.data.success) {
      instance.value = null;
      stopHeartbeat();
    } else {
      error.value = response.data.message || 'Failed to stop instance';
    }
  } catch (err: any) {
    error.value = err.response?.data?.message || 'An error occurred while stopping the instance';
  } finally {
    isLoading.value = false;
  }
};

const startHeartbeat = () => {
  if (heartbeatInterval) return;

  heartbeatInterval = window.setInterval(async () => {
    try {
      await axios.post('/pixel-streaming/heartbeat');
    } catch (err) {
      console.error('Heartbeat failed:', err);
    }
  }, 30000); // Send heartbeat every 30 seconds
};

const stopHeartbeat = () => {
  if (heartbeatInterval) {
    clearInterval(heartbeatInterval);
    heartbeatInterval = null;
  }
};

const openStream = () => {
  if (instance.value?.streamingUrl) {
    window.open(instance.value.streamingUrl, '_blank');
  }
};

onMounted(() => {
  if (instance.value) {
    startHeartbeat();
  }
});

onUnmounted(() => {
  stopHeartbeat();
});
</script>

<template>
  <div class="min-h-screen bg-gradient-to-br from-gray-900 via-blue-900 to-purple-900">
    <div class="container mx-auto px-4 py-16">
      <div class="max-w-4xl mx-auto">
        <!-- Header -->
        <div class="text-center mb-12">
          <h1 class="text-5xl font-bold text-white mb-4">
            Pixel Streaming Orchestrator
          </h1>
          <p class="text-xl text-gray-300">
            Launch your game instance with one click
          </p>
        </div>

        <!-- Error Message -->
        <div v-if="error" class="mb-6 p-4 bg-red-500/20 border border-red-500 rounded-lg text-red-200">
          {{ error }}
        </div>

        <!-- Main Card -->
        <div class="bg-white/10 backdrop-blur-lg rounded-2xl shadow-2xl p-8 border border-white/20">
          <!-- No Active Instance -->
          <div v-if="!instance" class="text-center">
            <div class="mb-8">
              <svg class="w-24 h-24 mx-auto text-blue-400 mb-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 15l-2 5L9 9l11 4-5 2zm0 0l5 5M7.188 2.239l.777 2.897M5.136 7.965l-2.898-.777M13.95 4.05l-2.122 2.122m-5.657 5.656l-2.12 2.122"></path>
              </svg>
              <h2 class="text-3xl font-bold text-white mb-2">Ready to Start</h2>
              <p class="text-gray-300">No active instance running</p>
            </div>

            <button
              @click="startInstance"
              :disabled="isLoading"
              class="px-8 py-4 bg-gradient-to-r from-blue-500 to-purple-600 text-white text-lg font-semibold rounded-lg hover:from-blue-600 hover:to-purple-700 transition-all transform hover:scale-105 disabled:opacity-50 disabled:cursor-not-allowed disabled:transform-none"
            >
              <span v-if="!isLoading">🚀 Launch Game Instance</span>
              <span v-else>⏳ Starting...</span>
            </button>
          </div>

          <!-- Active Instance -->
          <div v-else class="space-y-6">
            <div class="text-center">
              <div class="inline-flex items-center gap-2 px-4 py-2 bg-green-500/20 border border-green-500 rounded-full text-green-300 mb-4">
                <span class="w-2 h-2 bg-green-400 rounded-full animate-pulse"></span>
                <span class="font-semibold">{{ instance.status === 'running' ? 'Running' : 'Starting...' }}</span>
              </div>

              <h2 class="text-3xl font-bold text-white mb-2">Instance Active</h2>
              <p class="text-gray-300">Port: {{ instance.port }}</p>
            </div>

            <!-- Instance Details -->
            <div class="bg-black/30 rounded-lg p-6 space-y-3">
              <div class="flex justify-between items-center">
                <span class="text-gray-400">Instance ID:</span>
                <span class="text-white font-mono">{{ instance.id }}</span>
              </div>
              <div class="flex justify-between items-center">
                <span class="text-gray-400">Status:</span>
                <span class="text-white capitalize">{{ instance.status }}</span>
              </div>
              <div class="flex justify-between items-center">
                <span class="text-gray-400">Streaming URL:</span>
                <span class="text-white font-mono text-sm truncate max-w-xs">{{ instance.streamingUrl }}</span>
              </div>
            </div>

            <!-- Action Buttons -->
            <div class="flex gap-4">
              <button
                @click="openStream"
                :disabled="instance.status !== 'running'"
                class="flex-1 px-6 py-3 bg-gradient-to-r from-green-500 to-emerald-600 text-white font-semibold rounded-lg hover:from-green-600 hover:to-emerald-700 transition-all disabled:opacity-50 disabled:cursor-not-allowed"
              >
                🎮 Open Stream
              </button>

              <button
                @click="stopInstance"
                :disabled="isLoading"
                class="flex-1 px-6 py-3 bg-gradient-to-r from-red-500 to-pink-600 text-white font-semibold rounded-lg hover:from-red-600 hover:to-pink-700 transition-all disabled:opacity-50 disabled:cursor-not-allowed"
              >
                <span v-if="!isLoading">⏹️ Stop Instance</span>
                <span v-else>⏳ Stopping...</span>
              </button>
            </div>

            <!-- Info Note -->
            <div class="text-center text-sm text-gray-400 mt-4">
              <p>💡 Your instance will automatically stop after 30 minutes of inactivity</p>
            </div>
          </div>
        </div>

        <!-- Info Cards -->
        <div class="grid md:grid-cols-3 gap-6 mt-8">
          <div class="bg-white/5 backdrop-blur rounded-lg p-6 border border-white/10">
            <div class="text-3xl mb-2">⚡</div>
            <h3 class="text-white font-semibold mb-1">Fast Deploy</h3>
            <p class="text-gray-400 text-sm">Instances start in seconds</p>
          </div>

          <div class="bg-white/5 backdrop-blur rounded-lg p-6 border border-white/10">
            <div class="text-3xl mb-2">🔒</div>
            <h3 class="text-white font-semibold mb-1">Isolated</h3>
            <p class="text-gray-400 text-sm">Each user gets their own instance</p>
          </div>

          <div class="bg-white/5 backdrop-blur rounded-lg p-6 border border-white/10">
            <div class="text-3xl mb-2">📊</div>
            <h3 class="text-white font-semibold mb-1">Managed</h3>
            <p class="text-gray-400 text-sm">Automatic lifecycle management</p>
          </div>
        </div>
      </div>
    </div>
  </div>
</template>

<style scoped>
@keyframes pulse {
  0%, 100% {
    opacity: 1;
  }
  50% {
    opacity: 0.5;
  }
}

.animate-pulse {
  animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
}
</style>
