// /ui/export-gpt/export-gpt.js
(function () {
  'use strict';

  /** 1) Добавляем кнопку рядом с обычным "Экспорт" */
  function ensureGptButton() {
    const placeAfter = document.getElementById('btnExport');
    if (!placeAfter) return;
    if (document.getElementById('btnExportGPT')) return;

    const btn = document.createElement('button');
    btn.className = 'btn';
    btn.id = 'btnExportGPT';
    btn.textContent = 'Экспорт GPT';
    placeAfter.insertAdjacentElement('afterend', btn);

    btn.addEventListener('click', openGPTExportModal);
  }

  /** 2) Открываем обычную модалку экспорта и "перенастраиваем" её под GPT-поток */
  function openGPTExportModal() {
    // Используем штатную функцию, чтобы сработали ваши расширения:
    // /ui/export-seo-lang/export-seo-lang.js + /ui/export-keywords/export-keywords.js
    if (typeof window.openExportModal !== 'function') return;
    window.openExportModal();

    // После отрисовки диалога — донастраиваем
    requestAnimationFrame(() => {
      const dlg  = document.querySelector('.xmodal__dlg');
      const head = dlg?.querySelector('.xmodal__title');
      const go   = dlg?.querySelector('#expGo');
      const actions = dlg?.querySelector('.xmodal__actions');

      if (!dlg || !go || !actions) return;

      if (head) head.textContent = 'Экспорт GPT (аудит дубликатов + дозаполнение SEO)';

      // 2.1. Кнопка "Начать сборку" (заменяем штатную, чтобы убрать её onclick из editor.js)
const goOrig  = go;
const goClone = goOrig.cloneNode(true);
goOrig.replaceWith(goClone);

goClone.id = 'gptStart';
goClone.type = 'button';
goClone.textContent = 'Начать сборку';


      // 2.2. Добавим кнопку "Экспорт" (второй шаг) и лог
      let gptExportBtn = document.createElement('button');
      gptExportBtn.className = 'btn primary';
      gptExportBtn.id = 'gptExport';
      gptExportBtn.textContent = 'Экспорт';
      gptExportBtn.disabled = true;
      actions.appendChild(gptExportBtn);

      let log = document.createElement('div');
      log.className = 'gpt-log';
      log.id = 'gptLog';
      log.innerHTML = '<span class="muted">Готово к аудиту. Нажмите «Начать сборку».</span>';
      dlg.appendChild(log);

      // 2.3. Обработчики шагов
      document.getElementById('gptStart').addEventListener('click', async (e) => {
  e.preventDefault();
  e.stopImmediatePropagation();
        const params = collectParams(dlg);
        const jobId = 'gpt_' + Date.now();

        dlg.dataset.jobId = jobId;
        writeLog('Старт GPT-аудита…', 'muted');

        // Предварительная проверка/подготовка на сервере (короткий шаг)
        try {
          const qs = new URLSearchParams({ action: 'precheck', job_id: jobId, ...params });
          const r = await fetch('/editor/gpt_export.php?' + qs.toString(), { cache: 'no-store' });
          const j = await r.json();
          if (!j.ok) throw new Error(j.error || 'precheck failed');
          (j.log || []).forEach(line => writeLog(line.text, line.level));
          writeLog('Аудит завершён. Можно запускать экспорт.', 'ok');
          gptExportBtn.disabled = false;
        } catch (e) {
          writeLog('Ошибка precheck: ' + e.message, 'err');
        }
      });

      document.getElementById('gptExport').addEventListener('click', (e) => {
  e.preventDefault();
  e.stopImmediatePropagation();
        const params = collectParams(dlg);
        const jobId = dlg.dataset.jobId || ('gpt_' + Date.now());

        // 1) Запускаем опрос лога
        const timer = setInterval(async () => {
          try {
            const qs = new URLSearchParams({ action: 'log', job_id: jobId, t: Date.now() });
            const r = await fetch('/editor/gpt_export.php?' + qs.toString(), { cache: 'no-store' });
            const j = await r.json();
            if (j.ok && Array.isArray(j.lines)) {
              j.lines.forEach(s => writeLog(s));
            }
            if (j.done) {
              writeLog('Сборка завершена.', 'ok');
              clearInterval(timer);
            }
          } catch (e) {
            // молча, чтобы не сыпать ошибками при частых опросах
          }
        }, 1000);

        // 2) Запускаем истинный экспорт (со всеми файлами) в НЕВИДИМОМ <iframe>,
        // чтобы не перезагружать редактор и параллельно смотреть лог
        const iframe = document.createElement('iframe');
        iframe.style.display = 'none';

        const qs = new URLSearchParams({
          action: 'export',
          // ключ: включаем спецрежим финализатора
          gpt_mode: '1',
          job_id: jobId,
          // штатные параметры экспорта
          domain: params.domain,
          https: params.https,
          www_mode: params.www_mode,
          force_host: params.force_host,
          primary_lang: params.primary_lang,
          seo_lang: params.seo_lang,
          seo_per_lang: params.seo_per_lang,
          seo_langs: params.seo_langs,
          meta_keywords: params.meta_keywords,
          breadcrumbs: params.breadcrumbs,
          stats_domain: params.stats_domain,
          // параметры админ‑панели
          with_admin: params.with_admin,
          admin_dir: params.admin_dir,
          admin_login: params.admin_login,
          admin_password: params.admin_password,
          admin_stats: params.admin_stats
        });

        iframe.src = '/editor/export.php?' + qs.toString();
        document.body.appendChild(iframe);
        writeLog('Идёт сборка и упаковка ZIP…', 'muted');
      });

            function collectParams(ctx) {
        // Берём значения из штатной модалки экспорта и расширений
        const d   = (ctx.querySelector('#expDomain')?.value || '').trim();
        const https = ctx.querySelector('#expHttps')?.checked ? '1' : '0';
        const wwwEl = [...ctx.querySelectorAll('input[name="expWWW"]')].find(x => x.checked);
        const www   = wwwEl ? wwwEl.value : 'keep';
        const force = ctx.querySelector('#expForce')?.checked ? '1' : '0';
        // Берём primary lang из модалки; если не выбрано — 'en' как безопасный дефолт
        const lang  = (ctx.querySelector('#expLang')?.value || 'en').trim();

        // Параметры, которые подмешивают ваши расширения
        const seoPerLang = (localStorage.getItem('export_seo_per_lang') || '1');
        const seoLang    = (localStorage.getItem('export_seo_lang')      || lang);
        const seoLangs   = (localStorage.getItem('export_seo_langs')     || '');

        // export-keywords добавляет своё поле (если включено)
        const mk = ctx.querySelector('input[name="expMetaKeywords"]')?.value || '';
        const breadcrumbs = (ctx.querySelector('input[name="expBreadcrumbs"]')?.checked ? '1' : '1');
        const statsDomain = (ctx.querySelector('#expStatsDomain')?.value || '').trim();

        // Наши поля админ‑панели
        const withAdmin = ctx.querySelector('#expWithAdmin')?.checked ? '1' : '0';
        const adminDir = (ctx.querySelector('input[name="admin_dir"]')?.value || '').trim();
        const adminLogin = (ctx.querySelector('input[name="admin_login"]')?.value || '').trim();
        const adminPassword = ctx.querySelector('input[name="admin_password"]')?.value || '';
        
        // Галочка "без статистики"
        const noStatsCheckbox = ctx.querySelector('#expAdminNoStats');
        const adminStats = (!noStatsCheckbox || !noStatsCheckbox.checked) ? '1' : '0';

        return {
          domain: d,
          https,
          www_mode: www,
          force_host: force,
          primary_lang: lang,
          seo_lang: seoLang,
          seo_per_lang: seoPerLang,
          seo_langs: seoLangs,
          meta_keywords: mk,
          breadcrumbs,
          stats_domain: statsDomain,
          with_admin: withAdmin,
          admin_dir: adminDir,
          admin_login: adminLogin,
          admin_password: adminPassword,
          admin_stats: adminStats
        };
      }


      function writeLog(text, level) {
        const el = document.getElementById('gptLog');
        if (!el) return;
        const span = document.createElement('div');
        span.className = level ? level : '';
        span.textContent = text;
        el.appendChild(span);
        el.scrollTop = el.scrollHeight;
      }
    });
  }

  // Инициализация
  document.addEventListener('DOMContentLoaded', ensureGptButton);
})();
