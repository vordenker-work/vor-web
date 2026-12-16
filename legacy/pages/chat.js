/**
 * AI-Career Bridge - Chat & Notification Module
 * Handles WebSockets, Chat messages, and Recruiters Notifications when students apply.
 */

import { STATE, BASE_URL, API_BASE, authHeaders, showToast, switchTab } from '../app.js';
import { loadApplicantsFromBackend } from './applicants.js';

export let chatSocket = null;
export let notificationHistory = [];

export function toggleNotificationDropdown() {
  const dropdown = document.getElementById('notification-dropdown');
  if (dropdown) {
    dropdown.classList.toggle('hidden');
  }
}

export function addNotification(message, applicant = null) {
  notificationHistory.unshift({
    message: message,
    timestamp: new Date().toLocaleTimeString('vi-VN', { hour: '2-digit', minute: '2-digit' }),
    applicant: applicant
  });
  
  if (notificationHistory.length > 10) {
    notificationHistory.pop();
  }
  
  updateNotificationUI();
}

export function updateNotificationUI() {
  const badge = document.getElementById('notification-badge');
  const list = document.getElementById('notification-list');
  if (!list) return;
  
  if (notificationHistory.length > 0) {
    if (badge) badge.classList.remove('hidden');
    list.innerHTML = notificationHistory.map((n, idx) => {
      const clickableClass = n.applicant ? ' cursor-pointer hover:border-cyan-400/50 hover:bg-slate-900/80 transition duration-150' : '';
      const clickAttr = n.applicant ? ` onclick="handleNotificationClick(${idx})"` : '';
      return `
        <div class="p-2.5 rounded-xl bg-slate-900/45 border border-slate-800/60 flex flex-col gap-1${clickableClass}"${clickAttr}>
          <p class="text-slate-300 leading-normal font-medium">${n.message}</p>
          <span class="text-[9px] text-slate-500 self-end">${n.timestamp}</span>
        </div>
      `;
    }).join('');
  } else {
    if (badge) badge.classList.add('hidden');
    list.innerHTML = `<p class="text-center py-4 text-slate-500">Chưa có thông báo nào mới.</p>`;
  }
}

export function handleNotificationClick(idx) {
  const item = notificationHistory[idx];
  if (item && item.applicant) {
    showApplicantDetails(item.applicant);
  }
}

export function clearNotifications() {
  notificationHistory = [];
  updateNotificationUI();
}

export async function loadNotificationsFromBackend() {
  if (!STATE.user || !STATE.user.isLoggedIn || !STATE.token) {
    notificationHistory = [];
    updateNotificationUI();
    return;
  }
  try {
    const response = await fetch(`${API_BASE}/recruiter/notifications`, {
      headers: authHeaders()
    });
    if (response.ok) {
      const data = await response.json();
      notificationHistory = data;
      updateNotificationUI();
    }
  } catch (error) {
    console.error("Failed to load notifications from backend:", error);
  }
}

export function initWebSocket() {
  const apiUrl = new URL(BASE_URL);
  const wsProtocol = apiUrl.protocol === 'https:' ? 'wss' : 'ws';
  const tokenParam = STATE.token ? `?token=${encodeURIComponent(STATE.token)}` : '';
  const wsUrl = `${wsProtocol}://${apiUrl.host}/ws${tokenParam}`;
  
  console.log("Connecting to WebSocket:", wsUrl);
  chatSocket = new WebSocket(wsUrl);

  chatSocket.onopen = () => {
    console.log("WebSocket connected successfully.");
  };

  chatSocket.onmessage = async (event) => {
    try {
      const data = JSON.parse(event.data);
      if (data.type === 'notification') {
        const isMyJob = !STATE.user.isLoggedIn || !data.applicant || data.applicant.job_company.toLowerCase() === STATE.user.name.toLowerCase();

        if (isMyJob) {
          showToast(data.message, 'success', data.applicant);
          addNotification(data.message, data.applicant);
        }

        if (STATE.activeTab === 'applicants') {
          loadApplicantsFromBackend();
        }
      } else if (data.type === 'status_update' || data.type === 'job_status_update') {
        if (STATE.activeTab === 'applicants') {
          loadApplicantsFromBackend();
        }
      }
    } catch (e) {
      console.error("Failed to parse incoming WebSocket message:", e);
    }
  };

  chatSocket.onclose = () => {
    console.log("WebSocket disconnected. Reconnecting in 3 seconds...");
    setTimeout(initWebSocket, 3000);
  };

  chatSocket.onerror = (err) => {
    console.error("WebSocket connection error:", err);
  };
}

export function showApplicantDetails(applicant) {
  if (!applicant) return;
  
  document.getElementById('applicant-modal-name').innerText = applicant.name || "Candidate Name";
  document.getElementById('applicant-modal-email').innerText = applicant.email || "candidate@email.com";
  document.getElementById('applicant-modal-major').innerText = applicant.major || "Chưa cập nhật";
  
  let yearText = "Năm 1";
  if (applicant.student_year) {
    yearText = `Năm ${applicant.student_year}`;
  }
  document.getElementById('applicant-modal-year').innerText = yearText;
  document.getElementById('applicant-modal-job').innerText = applicant.job_title || "Software Engineer";
  document.getElementById('applicant-modal-company').innerText = applicant.job_company || "Vercel";
  
  const initials = (applicant.name || "U").charAt(0).toUpperCase();
  document.getElementById('applicant-modal-avatar').innerText = initials;
  
  const modal = document.getElementById('applicant-detail-modal');
  if (modal) {
    modal.classList.remove('hidden');
  }
  if (window.lucide) window.lucide.createIcons();
}

export function closeApplicantModal() {
  const modal = document.getElementById('applicant-detail-modal');
  if (modal) {
    modal.classList.add('hidden');
  }
}

// Bind to window for HTML inline access
window.toggleNotificationDropdown = toggleNotificationDropdown;
window.handleNotificationClick = handleNotificationClick;
window.clearNotifications = clearNotifications;
window.showApplicantDetails = showApplicantDetails;
window.closeApplicantModal = closeApplicantModal;
window.initWebSocket = initWebSocket;
window.loadNotificationsFromBackend = loadNotificationsFromBackend;
