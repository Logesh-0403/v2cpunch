/**
 * V2C LogIn – Client-Side Device Identification & Registration Helper
 * file: assets/js/device-id.js
 */
(function() {
  'use strict';

  const STORAGE_KEY = 'v2c_device_uuid';
  const COOKIE_NAME = 'v2c_device_uuid';

  function generateUUID() {
    if (typeof crypto !== 'undefined' && crypto.randomUUID) {
      return crypto.randomUUID();
    }
    return 'v2c-' + 'xxxxxxxx-xxxx-4xxx-yxxx-xxxxxxxxxxxx'.replace(/[xy]/g, function(c) {
      const r = Math.random() * 16 | 0;
      const v = c === 'x' ? r : (r & 0x3 | 0x8);
      return v.toString(16);
    });
  }

  function getCookie(name) {
    const value = `; ${document.cookie}`;
    const parts = value.split(`; ${name}=`);
    if (parts.length === 2) return parts.pop().split(';').shift();
    return null;
  }

  function setCookie(name, value, days) {
    const date = new Date();
    date.setTime(date.getTime() + (days * 24 * 60 * 60 * 1000));
    const expires = `; expires=${date.toUTCString()}`;
    document.cookie = `${name}=${value || ''}${expires}; path=/; SameSite=Lax`;
  }

  function getOrCreateDeviceUUID() {
    let uuid = null;
    try {
      uuid = localStorage.getItem(STORAGE_KEY);
    } catch (e) {}

    if (!uuid) {
      uuid = getCookie(COOKIE_NAME);
    }

    if (!uuid) {
      uuid = generateUUID();
    }

    // Persist to both localStorage and cookie
    try {
      localStorage.setItem(STORAGE_KEY, uuid);
    } catch (e) {}
    setCookie(COOKIE_NAME, uuid, 3650); // 10 years

    return uuid;
  }

  function detectPlatform() {
    const ua = navigator.userAgent || '';
    if (/iPhone|iPad|iPod/i.test(ua)) return 'iOS';
    if (/Android/i.test(ua)) return 'Android';
    if (/Windows/i.test(ua)) return 'Windows';
    if (/Macintosh|Mac OS X/i.test(ua)) return 'macOS';
    if (/Linux/i.test(ua)) return 'Linux';
    return 'Other';
  }

  function detectBrowser() {
    const ua = navigator.userAgent || '';
    if (/Edg\//i.test(ua)) return 'Edge';
    if (/Chrome\//i.test(ua) && !/Edg\//i.test(ua)) return 'Chrome';
    if (/Safari\//i.test(ua) && !/Chrome\//i.test(ua)) return 'Safari';
    if (/Firefox\//i.test(ua)) return 'Firefox';
    if (/SamsungBrowser/i.test(ua)) return 'Samsung Internet';
    if (/OPR\//i.test(ua) || /Opera/i.test(ua)) return 'Opera';
    return 'Browser';
  }

  function suggestDeviceName() {
    const platform = detectPlatform();
    const browser = detectBrowser();
    const ua = navigator.userAgent || '';

    if (platform === 'iOS') {
      if (/iPad/i.test(ua)) return `Apple iPad (${browser})`;
      return `Apple iPhone (${browser})`;
    }
    if (platform === 'Android') {
      let brand = 'Android Phone';
      if (/Samsung/i.test(ua)) brand = 'Samsung Galaxy';
      else if (/Pixel/i.test(ua)) brand = 'Google Pixel';
      else if (/OnePlus/i.test(ua)) brand = 'OnePlus';
      else if (/Xiaomi|Redmi/i.test(ua)) brand = 'Xiaomi';
      return `${brand} (${browser})`;
    }
    if (platform === 'Windows') {
      return `Windows PC (${browser})`;
    }
    if (platform === 'macOS') {
      return `Mac Computer (${browser})`;
    }
    return `${platform} Device (${browser})`;
  }

  function generateFingerprint() {
    const components = [
      navigator.userAgent || '',
      screen.width + 'x' + screen.height,
      screen.colorDepth || '',
      navigator.language || '',
      navigator.hardwareConcurrency || '',
      Intl.DateTimeFormat().resolvedOptions().timeZone || ''
    ];
    let hash = 0;
    const str = components.join('###');
    for (let i = 0; i < str.length; i++) {
      hash = ((hash << 5) - hash) + str.charCodeAt(i);
      hash |= 0;
    }
    return 'fp_' + Math.abs(hash).toString(16);
  }

  // Ensure UUID is initialized immediately
  const deviceUuid = getOrCreateDeviceUUID();

  window.V2CDevice = {
    getUUID: function() {
      return getOrCreateDeviceUUID();
    },

    getFingerprint: function() {
      return generateFingerprint();
    },

    detectPlatform: function() {
      return detectPlatform();
    },

    detectBrowser: function() {
      return detectBrowser();
    },

    getPlatformSummary: function() {
      return suggestDeviceName();
    },

    getDeviceInfo: function() {
      return {
        device_uuid: getOrCreateDeviceUUID(),
        device_fingerprint: generateFingerprint(),
        device_name: suggestDeviceName(),
        platform: detectPlatform(),
        browser: detectBrowser(),
        user_agent: navigator.userAgent || ''
      };
    },

    register: async function(customName) {
      const info = this.getDeviceInfo();
      if (customName && customName.trim()) {
        info.device_name = customName.trim();
      }

      const res = await fetch((window.BASE_URL || '') + '/api/devices.php?action=register_device', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(info)
      });
      return await res.json();
    },

    requestReplacement: async function(oldDeviceId, reason, customName) {
      const info = this.getDeviceInfo();
      info.old_device_id = oldDeviceId;
      info.reason = reason;
      if (customName && customName.trim()) {
        info.device_name = customName.trim();
      }

      const res = await fetch((window.BASE_URL || '') + '/api/devices.php?action=request_replacement', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify(info)
      });
      return await res.json();
    }
  };

})();
