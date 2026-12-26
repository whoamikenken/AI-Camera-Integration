<template>
  <div v-if="isOpen" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 dark:bg-slate-950/80 backdrop-blur-sm" @click.self="$emit('close')" @keydown.escape="$emit('close')">
    <div 
      class="bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 rounded-2xl max-w-4xl w-full p-6 space-y-5 max-h-[90vh] overflow-y-auto shadow-2xl"
      role="dialog"
      aria-modal="true"
      aria-labelledby="audit-modal-title"
    >
      <!-- Modal Header -->
      <div class="flex items-center justify-between border-b border-slate-200 dark:border-slate-800 pb-3">
        <div>
          <h3 id="audit-modal-title" class="text-base font-bold text-slate-900 dark:text-slate-100 flex items-center gap-2 flex-wrap">
            <span>👥 Device Audit &amp; Live Telemetry</span>
            <span v-if="device" class="text-xs px-2 py-0.5 rounded font-mono bg-indigo-50 dark:bg-indigo-500/15 text-indigo-700 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30 font-semibold">
              {{ device.name }} ({{ device.ip_address }})
            </span>
          </h3>
          <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
            Querying on-device face database and telemetry records via MQTT Protocol (<code class="font-mono text-indigo-600 dark:text-indigo-400 font-semibold">SearchPersonList</code> &amp; <code class="font-mono text-indigo-600 dark:text-indigo-400 font-semibold">ManualPushRecords</code>)
          </p>
        </div>
        <button @click="$emit('close')" aria-label="Close modal" class="text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 text-xl font-bold cursor-pointer">&times;</button>
      </div>

      <!-- Loading State -->
      <div v-if="loading" class="py-16 text-center text-slate-500 dark:text-slate-400 space-y-3">
        <div class="inline-block w-8 h-8 border-3 border-indigo-600 dark:border-indigo-400 border-t-transparent rounded-full animate-spin motion-reduce:animate-none"></div>
        <p class="text-xs font-semibold text-slate-700 dark:text-slate-300">Auditing camera storage &amp; hardware via MQTT protocol...</p>
      </div>

      <!-- Audit Results View -->
      <div v-else-if="auditData" class="space-y-5">
        <!-- Navigation Tabs -->
        <div class="flex items-center gap-2 border-b border-slate-200 dark:border-slate-800 pb-1 overflow-x-auto" role="tablist" aria-label="Audit Sub-Tabs">
          <button 
            id="tab-faces"
            role="tab"
            :aria-selected="activeTab === 'faces'"
            aria-controls="panel-faces"
            @click="activeTab = 'faces'"
            class="px-3.5 py-2 text-xs font-semibold rounded-t-xl transition-all cursor-pointer border-b-2 whitespace-nowrap"
            :class="activeTab === 'faces' ? 'text-indigo-600 dark:text-indigo-400 border-indigo-600 dark:border-indigo-400 bg-indigo-50/50 dark:bg-indigo-500/15' : 'text-slate-500 dark:text-slate-400 border-transparent hover:text-slate-800 dark:hover:text-slate-200'"
          >
            👥 Face Library Audit ({{ auditData.face_audit?.total_in_db || auditData.face_audit?.total_on_camera || 0 }})
          </button>
          <button 
            id="tab-logs"
            role="tab"
            :aria-selected="activeTab === 'logs'"
            aria-controls="panel-logs"
            @click="activeTab = 'logs'"
            class="px-3.5 py-2 text-xs font-semibold rounded-t-xl transition-all cursor-pointer border-b-2 whitespace-nowrap"
            :class="activeTab === 'logs' ? 'text-indigo-600 dark:text-indigo-400 border-indigo-600 dark:border-indigo-400 bg-indigo-50/50 dark:bg-indigo-500/15' : 'text-slate-500 dark:text-slate-400 border-transparent hover:text-slate-800 dark:hover:text-slate-200'"
          >
            📋 On-Device Logs &amp; Backfill ({{ auditData.recent_logs?.length || 0 }})
          </button>
          <button 
            id="tab-diagnostics"
            role="tab"
            :aria-selected="activeTab === 'diagnostics'"
            aria-controls="panel-diagnostics"
            @click="activeTab = 'diagnostics'"
            class="px-3.5 py-2 text-xs font-semibold rounded-t-xl transition-all cursor-pointer border-b-2 whitespace-nowrap"
            :class="activeTab === 'diagnostics' ? 'text-indigo-600 dark:text-indigo-400 border-indigo-600 dark:border-indigo-400 bg-indigo-50/50 dark:bg-indigo-500/15' : 'text-slate-500 dark:text-slate-400 border-transparent hover:text-slate-800 dark:hover:text-slate-200'"
          >
            📡 Diagnostics &amp; Telemetry
          </button>
        </div>

        <!-- TAB 1: Face Library Audit -->
        <div v-if="activeTab === 'faces'" id="panel-faces" role="tabpanel" aria-labelledby="tab-faces" class="space-y-4">
          <!-- Summary Cards -->
          <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
            <div class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-3 text-center">
              <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400 uppercase">Face Library (Hub)</div>
              <div class="text-xl font-bold text-slate-900 dark:text-slate-100 mt-0.5 font-mono">{{ auditData.face_audit?.total_in_db || 0 }}</div>
            </div>
            <div class="bg-emerald-50/50 dark:bg-emerald-500/15 border border-emerald-200 dark:border-emerald-500/30 rounded-xl p-3 text-center">
              <div class="text-[11px] font-medium text-emerald-700 dark:text-emerald-300 uppercase">Synced on Camera</div>
              <div class="text-xl font-bold text-emerald-600 dark:text-emerald-400 mt-0.5 font-mono">{{ auditData.face_audit?.synced_count || 0 }}</div>
            </div>
            <div class="bg-amber-50/50 dark:bg-amber-500/15 border border-amber-200 dark:border-amber-500/30 rounded-xl p-3 text-center">
              <div class="text-[11px] font-medium text-amber-800 dark:text-amber-300 uppercase">Missing on Camera</div>
              <div class="text-xl font-bold text-amber-600 dark:text-amber-400 mt-0.5 font-mono">{{ auditData.face_audit?.missing_on_camera_count || 0 }}</div>
            </div>
            <div class="bg-indigo-50/50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 rounded-xl p-3 text-center">
              <div class="text-[11px] font-medium text-indigo-800 dark:text-indigo-300 uppercase">Pending Queue</div>
              <div class="text-xl font-bold text-indigo-600 dark:text-indigo-400 mt-0.5 font-mono">{{ auditData.face_audit?.pending_count || 0 }}</div>
            </div>
          </div>

          <!-- Controls & Search Filter Bar -->
          <div class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200/80 dark:border-slate-700 p-3 rounded-xl flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3 shadow-2xs">
            <div class="flex items-center gap-2 flex-1">
              <!-- Search Input -->
              <div class="relative flex-1">
                <input 
                  v-model="userSearchQuery" 
                  type="text" 
                  aria-label="Search user by name, Custom ID, or badge"
                  placeholder="Search user by name, Custom ID, or badge..."
                  class="w-full bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg pl-8 pr-3 py-1.5 text-xs text-slate-800 dark:text-slate-100 placeholder-slate-400 dark:placeholder-slate-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500"
                />
                <span class="absolute left-2.5 top-2 text-slate-400 dark:text-slate-500 text-xs" aria-hidden="true">🔍</span>
              </div>

              <!-- Status Filter Dropdown -->
              <select 
                v-model="userStatusFilter" 
                aria-label="Filter by user status"
                class="bg-white dark:bg-slate-800 border border-slate-200 dark:border-slate-700 rounded-lg px-2.5 py-1.5 text-xs text-slate-700 dark:text-slate-100 focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-500 cursor-pointer"
              >
                <option value="ALL">All Users ({{ auditData.face_audit?.user_roster?.length || 0 }})</option>
                <option value="SYNCED">Synced Only ({{ auditData.face_audit?.synced_count || 0 }})</option>
                <option value="MISSING">Missing Only ({{ auditData.face_audit?.missing_on_camera_count || 0 }})</option>
                <option value="PENDING">Pending Only ({{ auditData.face_audit?.pending_count || 0 }})</option>
              </select>
            </div>

            <!-- Action Buttons -->
            <div class="flex items-center gap-2 justify-end">
              <button 
                v-if="auditData.face_audit?.camera_personnel?.length || auditData.face_audit?.user_roster?.some(u => u.status === 'UNTRACKED')"
                @click="importAllCameraPersonnel" 
                :disabled="importingAll"
                class="px-3 py-1.5 bg-emerald-600 hover:bg-emerald-700 text-white rounded-lg text-xs font-semibold shadow-xs transition-colors cursor-pointer flex items-center gap-1.5 disabled:opacity-50 shrink-0"
                title="Import on-camera face records into central database"
              >
                <span>📥</span> {{ importingAll ? 'Importing Faces...' : 'Import from Camera' }}
              </button>

              <button 
                v-if="auditData.face_audit?.missing_on_camera?.length"
                @click="syncAllMissingPersonnel" 
                :disabled="syncingAll"
                class="px-3 py-1.5 bg-amber-600 hover:bg-amber-700 text-white rounded-lg text-xs font-semibold shadow-xs transition-colors cursor-pointer flex items-center gap-1.5 disabled:opacity-50 shrink-0"
              >
                <span>⚡</span> {{ syncingAll ? 'Dispatching Jobs...' : `Sync All Missing (${auditData.face_audit.missing_on_camera.length})` }}
              </button>

              <button 
                @click="fetchAudit(true)" 
                class="px-3 py-1.5 bg-white dark:bg-slate-800 hover:bg-slate-100 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-slate-700 rounded-lg text-xs font-semibold shadow-xs transition-colors cursor-pointer flex items-center gap-1 shrink-0"
                title="Perform live MQTT re-query on camera hardware"
              >
                <span>🔄</span> Refresh Audit
              </button>
            </div>
          </div>

          <!-- Unified Personnel Roster Table -->
          <div class="border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden shadow-2xs">
            <div class="max-h-80 overflow-y-auto">
              <table class="w-full text-left text-xs">
                <thead class="bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-semibold uppercase text-[10px] sticky top-0 z-10 border-b border-slate-200 dark:border-slate-700">
                  <tr>
                    <th scope="col" class="px-3.5 py-2.5">User / Personnel</th>
                    <th scope="col" class="px-3.5 py-2.5">Custom ID</th>
                    <th scope="col" class="px-3.5 py-2.5">Access Category</th>
                    <th scope="col" class="px-3.5 py-2.5">Camera Sync Status</th>
                    <th scope="col" class="px-3.5 py-2.5 text-right">Actions</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                  <tr v-for="item in filteredUserRoster" :key="item.customize_id" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/80 transition-colors">
                    <!-- User Info & Avatar -->
                    <td class="px-3.5 py-2.5">
                      <div class="flex items-center gap-2.5">
                        <div class="w-8 h-8 rounded-full bg-slate-100 dark:bg-slate-800 border border-slate-200 dark:border-slate-700 overflow-hidden flex items-center justify-center shrink-0">
                          <img v-if="item.photo_url" :src="item.photo_url" alt="Photo" class="w-full h-full object-cover" />
                          <span v-else class="text-xs font-bold text-slate-600 dark:text-slate-300 font-mono">{{ item.name?.charAt(0) || '👤' }}</span>
                        </div>
                        <div>
                          <div class="font-bold text-slate-900 dark:text-slate-100 leading-tight">{{ item.name }}</div>
                          <div class="text-[10px] text-slate-500 dark:text-slate-400 font-mono">
                            {{ item.id_card ? `ID: ${item.id_card}` : (item.tel_num || 'Enrolled Face') }}
                          </div>
                        </div>
                      </div>
                    </td>

                    <!-- Custom ID -->
                    <td class="px-3.5 py-2.5 font-mono font-semibold text-slate-900 dark:text-slate-100">
                      #{{ item.customize_id }}
                    </td>

                    <!-- Access Category -->
                    <td class="px-3.5 py-2.5">
                      <span class="px-2 py-0.5 rounded text-[10px] font-semibold uppercase font-mono" :class="item.person_type === 1 ? 'bg-rose-50 dark:bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30' : 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30'">
                        {{ item.person_type === 1 ? 'Blacklist (Block)' : 'Whitelist (Allow)' }}
                      </span>
                    </td>

                    <!-- Sync Status Badge -->
                    <td class="px-3.5 py-2.5">
                      <span 
                        class="px-2 py-0.5 rounded text-[10px] font-bold font-mono inline-flex items-center gap-1"
                        :class="getSyncStatusClass(item.status)"
                      >
                        <span>{{ item.status === 'SYNCED' ? '✅' : (item.status === 'PENDING' ? '⏳' : (item.status === 'UNTRACKED' ? 'ℹ️' : '⚠️')) }}</span>
                        <span>{{ item.status_label || item.status }}</span>
                      </span>
                    </td>

                    <!-- Action Buttons -->
                    <td class="px-3.5 py-2.5 text-right">
                      <div class="flex items-center justify-end gap-1.5">
                        <button 
                          v-if="item.id && (item.status === 'MISSING' || item.status === 'PENDING')"
                          @click="syncPersonNow(item.id)" 
                          class="px-2.5 py-1 bg-indigo-600 hover:bg-indigo-700 text-white rounded-md text-[11px] font-semibold cursor-pointer shadow-2xs transition-colors"
                          title="Dispatch MQTT EditPerson job to push user face to camera"
                        >
                          ⚡ Push to Camera
                        </button>
                        <button 
                          v-else-if="item.id && item.status === 'SYNCED'"
                          @click="syncPersonNow(item.id)" 
                          class="px-2.5 py-1 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 rounded-md text-[11px] font-semibold cursor-pointer transition-colors border border-slate-200 dark:border-slate-700"
                          title="Re-synchronize biometric face credential"
                        >
                          🔄 Resync
                        </button>

                        <button 
                          v-if="item.on_camera || item.status === 'SYNCED' || item.status === 'UNTRACKED'"
                          @click="deletePersonFromCamera(item)" 
                          :disabled="deletingId === item.customize_id"
                          class="px-2 py-1 bg-rose-50 dark:bg-rose-500/15 hover:bg-rose-100 dark:hover:bg-rose-500/25 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-500/30 rounded-md text-[11px] font-semibold cursor-pointer transition-colors disabled:opacity-50"
                          title="Dispatch MQTT DelPerson command to remove user from camera hardware"
                        >
                          {{ deletingId === item.customize_id ? 'Deleting...' : '🗑️ Remove' }}
                        </button>
                      </div>
                    </td>
                  </tr>

                  <!-- Empty State -->
                  <tr v-if="!filteredUserRoster.length">
                    <td colspan="5" class="px-3 py-8 text-center text-slate-500 dark:text-slate-400">
                      <div class="text-2xl mb-1">👥</div>
                      <div class="font-medium text-slate-700 dark:text-slate-200">No personnel records found matching filters.</div>
                      <div class="text-[11px] text-slate-400 dark:text-slate-400 mt-0.5">Enroll personnel in the Personnel &amp; Faces directory to sync to this camera fleet.</div>
                    </td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- TAB 2: On-Device Logs & Backfill -->
        <div v-else-if="activeTab === 'logs'" id="panel-logs" role="tabpanel" aria-labelledby="tab-logs" class="space-y-4">
          <!-- Backfill Quick Controls -->
          <div class="bg-indigo-50/80 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 p-4 rounded-xl space-y-3">
            <div class="flex items-center justify-between">
              <div>
                <h4 class="text-xs font-bold text-indigo-900 dark:text-indigo-200">📥 Backfill &amp; Fetch Current Device Logs</h4>
                <p class="text-[11px] text-indigo-700 dark:text-indigo-300">Trigger camera to push historical offline verification records (<code class="font-mono font-semibold">ManualPushRecords</code>) directly to central hub via WAN MQTT</p>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-2">
              <button @click="fetchLogsForWindow(1)" :disabled="pullingLogs" class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold disabled:opacity-50 cursor-pointer shadow-xs">
                ⏱️ Fetch Last 1 Hour
              </button>
              <button @click="fetchLogsForWindow(24)" :disabled="pullingLogs" class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold disabled:opacity-50 cursor-pointer shadow-xs">
                📅 Fetch Last 24 Hours
              </button>
              <button @click="fetchLogsForWindow(168)" :disabled="pullingLogs" class="px-3 py-1.5 bg-indigo-600 hover:bg-indigo-700 text-white rounded-lg text-xs font-semibold disabled:opacity-50 cursor-pointer shadow-xs">
                🗓️ Fetch Last 7 Days
              </button>
            </div>
          </div>

          <!-- Access Logs Table -->
          <div class="space-y-2">
            <h4 class="text-xs font-bold text-slate-900 dark:text-slate-100 uppercase tracking-wider">Recent Access Logs Recorded for {{ device?.name }}</h4>
            <div class="border border-slate-200 dark:border-slate-800 rounded-xl overflow-hidden max-h-64 overflow-y-auto">
              <table class="w-full text-left text-xs">
                <thead class="bg-slate-100 dark:bg-slate-800 text-slate-600 dark:text-slate-300 font-semibold uppercase text-[10px] sticky top-0 border-b border-slate-200 dark:border-slate-700">
                  <tr>
                    <th scope="col" class="px-3 py-2">Captured At</th>
                    <th scope="col" class="px-3 py-2">Name / Person</th>
                    <th scope="col" class="px-3 py-2">Similarity</th>
                    <th scope="col" class="px-3 py-2">Status</th>
                  </tr>
                </thead>
                <tbody class="divide-y divide-slate-200 dark:divide-slate-800">
                  <tr v-for="log in auditData.recent_logs" :key="log.id" class="hover:bg-slate-50/80 dark:hover:bg-slate-800/80">
                    <td class="px-3 py-2 font-mono text-slate-600 dark:text-slate-300">{{ formatDateTime(log.captured_at) }}</td>
                    <td class="px-3 py-2 font-medium text-slate-900 dark:text-slate-100">{{ log.person_name || 'Unregistered' }}</td>
                    <td class="px-3 py-2 font-mono text-indigo-600 dark:text-indigo-400 font-bold">{{ log.similarity ? `${log.similarity}%` : '--' }}</td>
                    <td class="px-3 py-2">
                      <span class="px-2 py-0.5 rounded text-[10px] font-bold" :class="log.verify_status === 1 ? 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-800 dark:text-emerald-300' : 'bg-rose-100 dark:bg-rose-500/20 text-rose-800 dark:text-rose-300'">
                        {{ log.verify_status === 1 ? 'ALLOWED' : 'DENIED' }}
                      </span>
                    </td>
                  </tr>
                  <tr v-if="!auditData.recent_logs?.length">
                    <td colspan="4" class="px-3 py-6 text-center text-slate-500 dark:text-slate-400 italic">No verification logs recorded for this camera yet.</td>
                  </tr>
                </tbody>
              </table>
            </div>
          </div>
        </div>

        <!-- TAB 3: Diagnostics & Telemetry -->
        <div v-else-if="activeTab === 'diagnostics'" id="panel-diagnostics" role="tabpanel" aria-labelledby="tab-diagnostics" class="space-y-4">
          <!-- Real-Time Hardware & System Params -->
          <div class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-4 space-y-3">
            <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200 flex items-center justify-between flex-wrap gap-2">
              <span>🖥️ System &amp; Hardware Telemetry (MQTT <code class="font-mono text-indigo-600 dark:text-indigo-400">GetSysParam</code> &amp; <code class="font-mono text-indigo-600 dark:text-indigo-400">GetDeviceInformation</code>)</span>
              <span class="text-[10px] px-2 py-0.5 rounded bg-emerald-100 dark:bg-emerald-500/20 text-emerald-800 dark:text-emerald-300 font-bold">LIVE VIA MQTT</span>
            </h4>
            
            <div v-if="auditData.realtime_hardware?.sys_param || auditData.hardware_info" class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-xs font-mono text-slate-800 dark:text-slate-200">
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">Device ID:</span> {{ auditData.realtime_hardware?.sys_param?.DeviceID || auditData.hardware_info?.DeviceID || auditData.device?.device_id }}</div>
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">Camera Name:</span> {{ auditData.realtime_hardware?.sys_param?.Name || auditData.hardware_info?.Name || auditData.device?.name }}</div>
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">Firmware Version:</span> {{ auditData.realtime_hardware?.sys_param?.Version || auditData.hardware_info?.Version || 'v4.2.1-std' }}</div>
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">Network Transport:</span> MQTT WAN (Port 1883)</div>
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">MQTT Command Topic:</span> {{ auditData.device?.mqtt_topic || `mqtt/face/${auditData.device?.device_id}` }}</div>
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">Device Type:</span> {{ auditData.realtime_hardware?.device_info?.DeviceType ?? auditData.hardware_info?.DeviceType ?? 0 }} (IPC Camera)</div>
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">Enrolled Faces Count:</span> {{ auditData.face_audit?.synced_count ?? auditData.face_audit?.total_on_camera ?? 0 }} / {{ auditData.face_audit?.total_in_db ?? 10000 }}</div>
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">Last Heartbeat:</span> {{ formatDateTime(auditData.device?.last_heartbeat_at) || 'Never' }}</div>
            </div>
            <div v-else class="text-xs text-slate-500 dark:text-slate-400 italic">No detailed hardware telemetry payload returned.</div>
          </div>

          <!-- Real-Time MQTT Configuration on Camera -->
          <div class="bg-indigo-50/50 dark:bg-indigo-500/15 border border-indigo-200 dark:border-indigo-500/30 rounded-xl p-4 space-y-3">
            <h4 class="text-xs font-bold uppercase tracking-wider text-indigo-900 dark:text-indigo-200 flex items-center justify-between flex-wrap gap-2">
              <span>📡 On-Camera MQTT Configuration (MQTT <code class="font-mono text-indigo-600 dark:text-indigo-400">GetMQTTconfig</code>)</span>
              <span class="text-[10px] px-2 py-0.5 rounded font-bold" :class="auditData.realtime_hardware?.mqtt_param?.MQEnable === 1 || auditData.device?.is_online ? 'bg-emerald-100 dark:bg-emerald-500/20 text-emerald-800 dark:text-emerald-300' : 'bg-slate-200 dark:bg-slate-700 text-slate-700 dark:text-slate-200'">
                {{ auditData.realtime_hardware?.mqtt_param?.MQEnable === 1 || auditData.device?.is_online ? 'MQTT ENABLED' : 'MQTT CONFIGURED' }}
              </span>
            </h4>
            
            <div v-if="auditData.realtime_hardware?.mqtt_param" class="grid grid-cols-2 sm:grid-cols-3 gap-3 text-xs font-mono text-slate-800 dark:text-slate-200">
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">Broker Address:</span> {{ auditData.realtime_hardware.mqtt_param.MQAddr || '127.0.0.1' }}:{{ auditData.realtime_hardware.mqtt_param.MQPort || 1883 }}</div>
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">MQTT Topic:</span> {{ auditData.realtime_hardware.mqtt_param.MQTopic || auditData.device?.mqtt_topic }}</div>
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">Cloud Device ID:</span> {{ auditData.realtime_hardware.mqtt_param.MQCloudID || auditData.device?.device_id }}</div>
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">Heartbeat Interval:</span> {{ auditData.realtime_hardware.mqtt_param.KeepAliveInterval || 30 }}s</div>
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">Record Upload Mode:</span> {{ auditData.realtime_hardware.mqtt_param.RecordUploadType === 1 ? 'Upload with Photo' : 'Text Only' }}</div>
              <div><span class="text-slate-500 dark:text-slate-400 font-sans block text-[10px] uppercase">Breakpoint Resume:</span> {{ auditData.realtime_hardware.mqtt_param.ResumefromBreakpoint === 1 ? 'Active (Reliable)' : 'Disabled' }}</div>
            </div>
            <div v-else class="text-xs text-indigo-700 dark:text-indigo-300 italic">MQTT parameter telemetry configured on broker topic: {{ auditData.device?.mqtt_topic || `mqtt/face/${auditData.device?.device_id}` }}</div>
          </div>

          <!-- Real-Time Webhook & Flow Telemetry -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
            <div class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-4 space-y-2">
              <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">🔔 Webhook Subscriptions (HTTP <code class="font-mono text-indigo-600 dark:text-indigo-400">/action/GetSubscribe</code>)</h4>
              <div v-if="auditData.realtime_hardware?.subscribe_info" class="text-xs font-mono text-slate-800 dark:text-slate-200 space-y-1">
                <div><span class="text-slate-500 dark:text-slate-400 font-sans">Server Address:</span> {{ auditData.realtime_hardware.subscribe_info.SubscribeAddr || 'http://192.168.1.10:8000' }}</div>
                <div><span class="text-slate-500 dark:text-slate-400 font-sans">Heartbeat Interval:</span> {{ auditData.realtime_hardware.subscribe_info.BeatInterval || 30 }}s</div>
                <div><span class="text-slate-500 dark:text-slate-400 font-sans">Active Topics:</span> {{ auditData.realtime_hardware.subscribe_info.Topics?.join(', ') || 'Snap, VerifyWithSnap' }}</div>
              </div>
              <div v-else class="text-xs text-slate-500 dark:text-slate-400 italic">Webhook subscription query pending or inactive.</div>
            </div>

            <div class="bg-slate-50 dark:bg-slate-800/70 border border-slate-200 dark:border-slate-700 rounded-xl p-4 space-y-2">
              <h4 class="text-xs font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">📊 Real-Time Flow Counts (HTTP <code class="font-mono text-indigo-600 dark:text-indigo-400">/action/GetCount</code>)</h4>
              <div v-if="auditData.realtime_hardware?.flow_count" class="text-xs font-mono text-slate-800 dark:text-slate-200 space-y-1">
                <div><span class="text-slate-500 dark:text-slate-400 font-sans">Total Passage Count:</span> <strong class="text-indigo-600 dark:text-indigo-400">{{ auditData.realtime_hardware.flow_count.TotalCount || 0 }}</strong></div>
                <div><span class="text-slate-500 dark:text-slate-400 font-sans">Inward Passage:</span> {{ auditData.realtime_hardware.flow_count.InCount || 0 }}</div>
                <div><span class="text-slate-500 dark:text-slate-400 font-sans">Outward Passage:</span> {{ auditData.realtime_hardware.flow_count.OutCount || 0 }}</div>
              </div>
              <div v-else class="text-xs text-slate-500 dark:text-slate-400 italic">Flow count telemetry zero or disabled.</div>
            </div>
          </div>
        </div>
      </div>

      <!-- Footer -->
      <div class="flex justify-end pt-3 border-t border-slate-200 dark:border-slate-800">
        <button @click="$emit('close')" class="px-4 py-2 bg-slate-100 dark:bg-slate-800 hover:bg-slate-200 dark:hover:bg-slate-700 text-slate-700 dark:text-slate-200 text-xs font-semibold rounded-lg border border-slate-300 dark:border-slate-700 cursor-pointer transition-colors">
          Close Audit Window
        </button>
      </div>
    </div>
  </div>
</template>

<script setup>
import { ref, computed, watch } from 'vue';
import notify from '../utils/notify';
import { formatDateTime } from '../utils/date';
import apiClient from '../api/client';

const props = defineProps({
  isOpen: Boolean,
  device: Object,
});

const emit = defineEmits(['close']);

const loading = ref(false);
const pullingLogs = ref(false);
const activeTab = ref('faces');
const auditData = ref(null);

const userSearchQuery = ref('');
const userStatusFilter = ref('ALL');

const filteredUserRoster = computed(() => {
  const roster = auditData.value?.face_audit?.user_roster || auditData.value?.face_audit?.camera_list || [];
  if (!roster.length) return [];

  return roster.filter(user => {
    // Status filter
    if (userStatusFilter.value !== 'ALL') {
      if (userStatusFilter.value === 'SYNCED' && user.status !== 'SYNCED') return false;
      if (userStatusFilter.value === 'MISSING' && user.status !== 'MISSING') return false;
      if (userStatusFilter.value === 'PENDING' && user.status !== 'PENDING') return false;
    }

    // Text search query
    if (userSearchQuery.value.trim()) {
      const q = userSearchQuery.value.toLowerCase().trim();
      const matchName = user.name && user.name.toLowerCase().includes(q);
      const matchCustomId = String(user.customize_id || '').includes(q);
      const matchIdCard = user.id_card && user.id_card.toLowerCase().includes(q);
      const matchTel = user.tel_num && user.tel_num.toLowerCase().includes(q);
      if (!matchName && !matchCustomId && !matchIdCard && !matchTel) {
        return false;
      }
    }

    return true;
  });
});

function getSyncStatusClass(status) {
  if (status === 'SYNCED') {
    return 'bg-emerald-50 dark:bg-emerald-500/15 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-500/30';
  }
  if (status === 'PENDING') {
    return 'bg-indigo-50 dark:bg-indigo-500/15 text-indigo-800 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-500/30';
  }
  if (status === 'UNTRACKED') {
    return 'bg-blue-50 dark:bg-blue-500/15 text-blue-800 dark:text-blue-300 border border-blue-200 dark:border-blue-500/30';
  }
  return 'bg-amber-50 dark:bg-amber-500/15 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-500/30';
}

watch(() => props.isOpen, (newVal) => {
  if (newVal && props.device) {
    userSearchQuery.value = '';
    userStatusFilter.value = 'ALL';
    fetchAudit();
  }
});

async function fetchAudit(isFresh = false) {
  if (!props.device) return;
  loading.value = true;
  try {
    const url = `/api/devices/${props.device.id}/audit` + (isFresh ? '?fresh=true' : '');
    const res = await apiClient.get(url);
    if (res.data.success) {
      auditData.value = res.data;
    } else {
      notify.error('Audit Query Failed', res.data.error || 'Could not query camera audit telemetry.');
    }
  } catch (err) {
    notify.error('Audit Error', err.response?.data?.message || err.message);
  } finally {
    loading.value = false;
  }
}

async function fetchLogsForWindow(hours) {
  if (!props.device) return;
  pullingLogs.value = true;
  try {
    const now = new Date();
    const past = new Date(now.getTime() - hours * 60 * 60 * 1000);

    const formatStr = (d) => d.toISOString().replace('T', ' ').slice(0, 19);

    const res = await apiClient.post(`/api/devices/${props.device.id}/manual-push-records`, {
      time_s: formatStr(past),
      time_e: formatStr(now),
    });

    if (res.data.success) {
      notify.success('Log Backfill Triggered', `Camera is streaming verification logs from the last ${hours} hour(s) over MQTT.`);
      setTimeout(fetchAudit, 2000);
    } else {
      notify.error('Backfill Failed', res.data.error || 'Camera rejected manual push request.');
    }
  } catch (err) {
    notify.error('Backfill Error', err.response?.data?.message || err.message);
  } finally {
    pullingLogs.value = false;
  }
}

const syncingAll = ref(false);
const importingAll = ref(false);

async function importAllCameraPersonnel() {
  if (!props.device) return;
  importingAll.value = true;
  try {
    const res = await apiClient.post(`/api/devices/${props.device.id}/import-personnel`);
    if (res.data.success) {
      notify.success('Import Completed', res.data.message || 'Personnel imported successfully from camera.');
      await fetchAudit();
    } else {
      notify.error('Import Failed', res.data.error || 'Failed to import personnel from camera.');
    }
  } catch (err) {
    notify.error('Import Error', err.response?.data?.message || err.message);
  } finally {
    importingAll.value = false;
  }
}

async function syncPersonNow(personnelId) {
  try {
    const res = await apiClient.post(`/api/personnel/${personnelId}/sync-now`, {
      device_id: props.device.id
    });
    if (res.data.message) {
      notify.success('Sync Task Queued', 'Person push job queued for dispatch to camera via WAN MQTT.');
      setTimeout(fetchAudit, 1500);
    }
  } catch (err) {
    notify.error('Sync Error', err.response?.data?.message || err.message);
  }
}

async function syncAllMissingPersonnel() {
  if (!auditData.value?.face_audit?.missing_on_camera?.length || !props.device) return;
  syncingAll.value = true;
  let count = 0;
  try {
    for (const person of auditData.value.face_audit.missing_on_camera) {
      if (person.id) {
        await apiClient.post(`/api/personnel/${person.id}/sync-now`, {
          device_id: props.device.id
        });
        count++;
      }
    }
    notify.success('Bulk Sync Queued', `Queued sync jobs for ${count} missing personnel record(s).`);
    setTimeout(fetchAudit, 2000);
  } catch (err) {
    notify.error('Bulk Sync Error', err.response?.data?.message || err.message);
  } finally {
    syncingAll.value = false;
  }
}

const deletingId = ref(null);

async function deletePersonFromCamera(user) {
  if (!props.device || !user.customize_id) return;

  const confirmed = await notify.confirm(
    'Remove User from Camera?',
    `Are you sure you want to remove user #${user.customize_id} (${user.name}) from camera hardware [${props.device.name}]?`,
    'Yes, Remove User',
    'Cancel',
    true
  );

  if (!confirmed) {
    return;
  }

  deletingId.value = user.customize_id;
  try {
    const res = await apiClient.post(`/api/devices/${props.device.id}/delete-person`, {
      customize_id: user.customize_id
    });

    if (res.data.success || res.data.code === 200) {
      notify.success('Removed from Camera', `Dispatched MQTT DelPerson job to remove #${user.customize_id} from camera.`);
      await fetchAudit(true);
    } else {
      notify.error('Delete Failed', res.data.error || 'Failed to delete user from camera.');
    }
  } catch (err) {
    notify.error('Delete Error', err.response?.data?.message || err.message);
  } finally {
    deletingId.value = null;
  }
}
</script>
