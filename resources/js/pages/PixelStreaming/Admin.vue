<script setup lang="ts">
import { ref } from 'vue';

interface Instance {
  id: number;
  user_id: number;
  user_name: string;
  user_email: string;
  status: string;
  port: number;
  streamingUrl: string;
  last_activity: string;
  created_at: string;
}

interface Props {
  instances: Instance[];
}

const props = defineProps<Props>();

const getStatusColor = (status: string) => {
  switch (status) {
    case 'running':
      return 'bg-green-500/20 border-green-500 text-green-300';
    case 'starting':
      return 'bg-yellow-500/20 border-yellow-500 text-yellow-300';
    case 'stopping':
      return 'bg-orange-500/20 border-orange-500 text-orange-300';
    default:
      return 'bg-gray-500/20 border-gray-500 text-gray-300';
  }
};
</script>

<template>
  <div class="min-h-screen bg-gradient-to-br from-gray-900 via-slate-900 to-gray-900">
    <div class="container mx-auto px-4 py-8">
      <!-- Header -->
      <div class="mb-8">
        <h1 class="text-4xl font-bold text-white mb-2">Instance Administration</h1>
        <p class="text-gray-400">Monitor and manage all active pixel streaming instances</p>
      </div>

      <!-- Stats -->
      <div class="grid md:grid-cols-4 gap-6 mb-8">
        <div class="bg-white/5 backdrop-blur rounded-lg p-6 border border-white/10">
          <div class="text-3xl mb-2">📊</div>
          <div class="text-3xl font-bold text-white">{{ instances.length }}</div>
          <div class="text-gray-400 text-sm">Active Instances</div>
        </div>

        <div class="bg-white/5 backdrop-blur rounded-lg p-6 border border-white/10">
          <div class="text-3xl mb-2">👥</div>
          <div class="text-3xl font-bold text-white">{{ new Set(instances.map(i => i.user_id)).size }}</div>
          <div class="text-gray-400 text-sm">Active Users</div>
        </div>

        <div class="bg-white/5 backdrop-blur rounded-lg p-6 border border-white/10">
          <div class="text-3xl mb-2">🚀</div>
          <div class="text-3xl font-bold text-white">{{ instances.filter(i => i.status === 'running').length }}</div>
          <div class="text-gray-400 text-sm">Running</div>
        </div>

        <div class="bg-white/5 backdrop-blur rounded-lg p-6 border border-white/10">
          <div class="text-3xl mb-2">⏳</div>
          <div class="text-3xl font-bold text-white">{{ instances.filter(i => i.status === 'starting').length }}</div>
          <div class="text-gray-400 text-sm">Starting</div>
        </div>
      </div>

      <!-- Instances Table -->
      <div class="bg-white/5 backdrop-blur rounded-lg border border-white/10 overflow-hidden">
        <div class="overflow-x-auto">
          <table class="w-full">
            <thead class="bg-black/30">
              <tr>
                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">ID</th>
                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">User</th>
                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Status</th>
                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Port</th>
                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">URL</th>
                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Last Activity</th>
                <th class="px-6 py-4 text-left text-xs font-semibold text-gray-400 uppercase tracking-wider">Started</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-white/10">
              <tr v-for="instance in instances" :key="instance.id" class="hover:bg-white/5 transition-colors">
                <td class="px-6 py-4 text-white font-mono text-sm">{{ instance.id }}</td>
                <td class="px-6 py-4">
                  <div class="text-white font-medium">{{ instance.user_name }}</div>
                  <div class="text-gray-400 text-sm">{{ instance.user_email }}</div>
                </td>
                <td class="px-6 py-4">
                  <span :class="getStatusColor(instance.status)" class="inline-flex items-center gap-2 px-3 py-1 border rounded-full text-xs font-semibold">
                    <span v-if="instance.status === 'running'" class="w-1.5 h-1.5 bg-green-400 rounded-full animate-pulse"></span>
                    <span v-else-if="instance.status === 'starting'" class="w-1.5 h-1.5 bg-yellow-400 rounded-full animate-pulse"></span>
                    {{ instance.status }}
                  </span>
                </td>
                <td class="px-6 py-4 text-white font-mono">{{ instance.port }}</td>
                <td class="px-6 py-4">
                  <a :href="instance.streamingUrl" target="_blank" class="text-blue-400 hover:text-blue-300 text-sm font-mono truncate max-w-xs block">
                    {{ instance.streamingUrl }}
                  </a>
                </td>
                <td class="px-6 py-4 text-gray-400 text-sm">{{ instance.last_activity }}</td>
                <td class="px-6 py-4 text-gray-400 text-sm">{{ instance.created_at }}</td>
              </tr>

              <tr v-if="instances.length === 0">
                <td colspan="7" class="px-6 py-12 text-center">
                  <div class="text-gray-400">
                    <div class="text-5xl mb-4">🎮</div>
                    <div class="text-lg">No active instances</div>
                  </div>
                </td>
              </tr>
            </tbody>
          </table>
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
