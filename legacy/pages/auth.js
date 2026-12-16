/**
 * AI-Career Bridge - Authentication Module
 * Handles Business & Admin Login, Business Registration (no sub-classification), and logout.
 */

import { ACCOUNT_ROLES, STATE, API_BASE, normalizeAccountRole, showToast, switchTab, syncAuthNav } from '../app.js';
import { renderJobs } from './jobs.js';
import { renderProfile } from './profile.js';
import { chatSocket, initWebSocket, loadNotificationsFromBackend } from './chat.js';

const LOCAL_ACCOUNTS_KEY = 'vor_local_accounts';

function getDefaultLocalAccounts() {
  return [
    {
      name: 'Vor Admin',
      title: 'System Administrator',
      email: 'admin@vor.work',
      password: 'Admin@123',
      role: ACCOUNT_ROLES.ADMIN,
      bio: '',
      skills: ['System Admin', 'Moderation'],
      created_at: '2026-01-01T00:00:00.000Z'
    },
    {
      name: 'Vordenker Corp',
      title: 'HR & Talent Acquisition',
      email: 'business@vor.work',
      password: 'Business@123',
      role: ACCOUNT_ROLES.BUSINESS,
      bio: '',
      skills: ['Recruitment', 'Tech Hiring'],
      created_at: '2026-01-01T00:00:00.000Z'
    }
  ];
}

function getLocalAccounts() {
  const defaults = getDefaultLocalAccounts();
  try {
    const stored = JSON.parse(localStorage.getItem(LOCAL_ACCOUNTS_KEY) || '[]');
    const merged = [...stored];
    let changed = false;
    for (const def of defaults) {
      if (!merged.some(acc => acc.email.toLowerCase() === def.email.toLowerCase())) {
        merged.push(def);
        changed = true;
      }
    }
    if (changed) {
      localStorage.setItem(LOCAL_ACCOUNTS_KEY, JSON.stringify(merged));
    }
    return merged;
  } catch {
    return defaults;
  }
}

function saveLocalAccounts(accounts) {
  localStorage.setItem(LOCAL_ACCOUNTS_KEY, JSON.stringify(accounts));
}

function applyAuthenticatedSession(userPayload, token, defaultAvatar) {
  STATE.token = token;
  localStorage.setItem('recruiter_token', token);

  STATE.user.isLoggedIn = true;
  STATE.user.role = normalizeAccountRole(userPayload.role);
  STATE.user.name = userPayload.name;
  STATE.user.title = userPayload.title;
  STATE.user.email = userPayload.email;
  STATE.user.bio = userPayload.bio || "";
  STATE.user.skills = Array.isArray(userPayload.skills)
    ? userPayload.skills
    : (userPayload.skills ? userPayload.skills.split(',').map(s => s.trim()).filter(Boolean) : []);
  STATE.user.created_at = userPayload.created_at || "";

  let avatarUrl = defaultAvatar;
  if (userPayload.bio) {
    try {
      const parsed = JSON.parse(userPayload.bio);
      if (parsed.avatar) avatarUrl = parsed.avatar;
    } catch (e) {}
  }
  STATE.user.avatar = userPayload.avatar || avatarUrl;

  localStorage.setItem('user', JSON.stringify(STATE.user));

  // Reconnect WebSocket with authenticated token
  if (chatSocket) {
    try { chatSocket.close(); } catch (e) {}
  } else {
    initWebSocket();
  }

  renderProfile();
  syncAuthNav();
  renderJobs();
  loadNotificationsFromBackend();
}

export async function handleLoginSubmit(event) {
  event.preventDefault();
  const email = document.getElementById('login-email').value.trim();
  const pass = document.getElementById('login-password').value;

  try {
    const response = await fetch(`${API_BASE}/recruiters/login`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ email, password: pass })
    });

    if (response.ok) {
      const result = await response.json();
      if (result.success) {
        applyAuthenticatedSession(
          result.user,
          result.access_token,
          "https://images.unsplash.com/photo-1534528741775-53994a69daeb?q=80&w=256&auto=format&fit=crop"
        );
        showToast(`Welcome back, ${STATE.user.name}!`);
        switchTab('jobs');
        document.getElementById('login-form').reset();
      }
    } else {
      const err = await response.json();
      showToast(err.detail || "Invalid credentials", "error");
    }
  } catch (e) {
    const localAccount = getLocalAccounts().find(
      acc => acc.email.toLowerCase() === email.toLowerCase() && acc.password === pass
    );
    if (localAccount) {
      applyAuthenticatedSession(
        localAccount,
        `local-${localAccount.role}-${Date.now()}`,
        "https://images.unsplash.com/photo-1534528741775-53994a69daeb?q=80&w=256&auto=format&fit=crop"
      );
      showToast(`Chào mừng trở lại, ${STATE.user.name}!`);
      switchTab('jobs');
      document.getElementById('login-form').reset();
      return;
    }
    console.error(e);
    showToast("Không thể kết nối backend hoặc sai thông tin đăng nhập.", "error");
  }
}

export async function handleRegisterSubmit(event) {
  event.preventDefault();
  const name = document.getElementById('reg-name').value.trim();
  const title = document.getElementById('reg-title').value.trim();
  const email = document.getElementById('reg-email').value.trim();
  const pass = document.getElementById('reg-pass').value;
  const confirm = document.getElementById('reg-confirm').value;

  if (pass !== confirm) {
    showToast("Validation Error: Passwords do not match.", "error");
    return;
  }

  try {
    const response = await fetch(`${API_BASE}/recruiters/register`, {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ name, title, email, password: pass, role: ACCOUNT_ROLES.BUSINESS })
    });

    if (response.ok) {
      const result = await response.json();
      if (result.success) {
        applyAuthenticatedSession(
          { ...result.user, role: normalizeAccountRole(result.user?.role) },
          result.access_token,
          "https://images.unsplash.com/photo-1494790108377-be9c29b29330?q=80&w=256&auto=format&fit=crop"
        );
        showToast(`Chào mừng ${name}! Tài khoản Doanh nghiệp đã được tạo và kích hoạt đầy đủ tính năng.`);
        switchTab('jobs');
        document.getElementById('register-form').reset();
      }
    } else {
      const err = await response.json();
      showToast(err.detail || "Registration failed", "error");
    }
  } catch (e) {
    const accounts = getLocalAccounts();
    if (accounts.some(acc => acc.email.toLowerCase() === email.toLowerCase())) {
      showToast("Email này đã được đăng ký.", "error");
      return;
    }

    const newBusinessAccount = {
      name,
      title,
      email,
      password: pass,
      role: ACCOUNT_ROLES.BUSINESS,
      bio: "",
      skills: [],
      created_at: new Date().toISOString()
    };
    accounts.push(newBusinessAccount);
    saveLocalAccounts(accounts);

    applyAuthenticatedSession(
      newBusinessAccount,
      `local-business-${Date.now()}`,
      "https://images.unsplash.com/photo-1494790108377-be9c29b29330?q=80&w=256&auto=format&fit=crop"
    );
    showToast(`Chào mừng ${name}! Tài khoản Doanh nghiệp đã được tạo và có thể sử dụng đầy đủ tính năng.`);
    switchTab('jobs');
    document.getElementById('register-form').reset();
  }
}

export function validatePasswords() {
  const pass = document.getElementById('reg-pass').value;
  const confirm = document.getElementById('reg-confirm').value;
  const errorText = document.getElementById('password-match-error');

  if (!errorText) return;

  if (confirm && pass !== confirm) {
    errorText.classList.remove('hidden');
  } else {
    errorText.classList.add('hidden');
  }
}

export function logout() {
  STATE.token = '';
  STATE.user = {
    isLoggedIn: false,
    role: ACCOUNT_ROLES.BUSINESS,
    name: "",
    title: "",
    email: "",
    avatar: "https://images.unsplash.com/photo-1535713875002-d1d0cf377fde?q=80&w=256&auto=format&fit=crop",
    skills: [],
    bio: "",
    appliedJobIds: [],
    created_at: ""
  };
  localStorage.removeItem('recruiter_token');
  localStorage.removeItem('user');
  
  // Reconnect WebSocket in Guest mode (no email)
  if (chatSocket) {
    try { chatSocket.close(); } catch(e){}
  } else {
    initWebSocket();
  }
  
  syncAuthNav();
  renderJobs();
  showToast("Signed out successfully.");
  switchTab('jobs');
}

// Bind to window for HTML inline access
window.handleLoginSubmit = handleLoginSubmit;
window.handleRegisterSubmit = handleRegisterSubmit;
window.validatePasswords = validatePasswords;
window.logout = logout;
