        .acc { display: flex; flex-direction: column; gap: 14px; }
        .acc-group { display: flex; flex-direction: column; gap: 10px; padding: 14px 16px; border-radius: 12px; background: #fafbfc; border: 1px solid #e8eaef; min-width: 0; }
        .acc-l { color: #8b90a0; font-size: 11px; font-weight: 650; text-transform: uppercase; letter-spacing: .08em; }
        .acc-opts { display: flex; flex-wrap: wrap; gap: 6px; }
        .acc label { margin: 0; }
        .acc label.chip { display: inline-flex; align-items: center; gap: 7px; height: 30px; padding: 0 12px 0 9px; border: 1px solid #e4e6ee; border-radius: 999px; background: #fff; color: #5c6172; font-weight: 500; font-size: 12.5px; white-space: nowrap; cursor: pointer; transition: border-color .15s, background .15s; }
        .acc label.chip:hover { border-color: #c9ceda; }
        .acc label.chip input { appearance: none; -webkit-appearance: none; width: 15px; height: 15px; margin: 0; border-radius: 4px; border: 1.5px solid #c5cad6; background: #fff; display: inline-block; flex-shrink: 0; cursor: pointer; }
        .acc label.chip input:checked { border-color: #1e1e2d; background: #1e1e2d url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='white' stroke-width='3.5' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='M5 12.5l4.5 4.5L19 7.5'/%3E%3C/svg%3E") center / 10px no-repeat; }
        .acc label.chip:has(input:checked) { background: #f4f5f8; border-color: #d5d8e2; color: #1e1e2d; }
        .acc label.chip:has(input:disabled) { cursor: default; }
        .acc label.chip input:disabled { cursor: default; }
        .acc label.chip input:focus-visible { box-shadow: 0 0 0 3px rgba(30,30,45,.16); outline: 0; }

        .sched { border: 1px solid #e6e8ef; border-radius: 14px; background: #fff; overflow: hidden; }
        .sched-tools { display: flex; align-items: center; justify-content: space-between; gap: 12px; padding: 12px 16px; background: #fafbfc; border-bottom: 1px solid #eef0f4; }
        .sched-apply { height: 30px; padding: 0 12px; border: 1px solid #e1e4ee; border-radius: 8px; background: #fff; color: #1e1e2d; font: inherit; font-size: 12px; font-weight: 600; cursor: pointer; }
        .sched-apply:hover { background: #f4f5f8; }
        .sched-head, .sched-row, .sched-source { display: grid; grid-template-columns: 36px minmax(132px, 168px) minmax(220px, 1fr) minmax(220px, 1fr); gap: 8px 16px; align-items: start; padding: 12px 16px; }
        .sched-head { padding-top: 10px; padding-bottom: 8px; color: #8b90a0; font-size: 11px; font-weight: 650; letter-spacing: .06em; text-transform: uppercase; border-bottom: 1px solid #f0f1f5; }
        .sched-source { background: #f7f8fb; border-bottom: 1px solid #eef0f4; }
        .sched-row { border-top: 1px solid #f3f4f7; }
        .sched-row:first-of-type { border-top: 0; }
        .sched-check { display: flex; align-items: center; height: 28px; }
        .sched-check input { width: 16px; height: 16px; margin: 0; accent-color: #1e1e2d; }
        .sched-role { display: flex; flex-direction: column; gap: 2px; padding-top: 4px; font-weight: 600; color: #1c1e2a; font-size: 13px; }
        .sched-note { font-weight: 500; color: #8b90a0; font-size: 11px; }
        .sched-hint { margin: 0; color: #8b90a0; font-size: 12px; line-height: 1.5; }

        .when { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; min-width: 0; }
        .when-label { position: absolute; width: 1px; height: 1px; overflow: hidden; clip: rect(0 0 0 0); }
        .when .kind { display: inline-flex; padding: 2px; border-radius: 8px; background: #f3f4f7; gap: 2px; }
        .when .kind label { display: inline-flex; align-items: center; height: 24px; padding: 0 8px; border-radius: 6px; margin: 0; font-weight: 550; font-size: 11.5px; color: #6b7080; cursor: pointer; }
        .when .kind input { position: absolute; opacity: 0; width: 1px; height: 1px; }
        .when .kind label:has(input:checked) { background: #fff; color: #1c1e2a; box-shadow: 0 1px 2px rgba(21,24,40,.08); }
        .when .hebrew, .when .heb-time { display: none; flex-wrap: wrap; gap: 6px; align-items: center; }
        .when .heb-time.always { display: inline-flex; }
        .when:has(input[value="hebrew"]:checked) .secular { display: none; }
        .when:has(input[value="hebrew"]:checked) .hebrew,
        .when:has(input[value="hebrew"]:checked) .heb-time { display: inline-flex; }
        .acc input[type=datetime-local], .acc input[type=date], .when input[type=time], .when input[type=number], .when select { height: 32px; padding: 0 8px; border: 1px solid #e4e6ee; border-radius: 8px; font: inherit; font-size: 12.5px; color: #1c1e2a; background: #fff; }
        .acc input[type=datetime-local]:focus, .acc input[type=date]:focus, .when input:focus, .when select:focus { outline: 0; border-color: #1e1e2d; box-shadow: 0 0 0 3px rgba(30,30,45,.1); }
        .when input[type=number] { width: 108px; }
        .when .hint { color: #a0a4b3; font-size: 11.5px; }
        .heb-out { color: #0f766e; font-size: 12px; font-weight: 500; }
        .heb-out.bad { color: #c62828; }
        .acc-foot { display: flex; justify-content: flex-end; }
        .acc .acc-save { height: 36px; padding: 0 18px; font-size: 13px; border-radius: 8px; background: #1e1e2d; }
        .acc .acc-save:hover { background: #2c2c42; }
        @media (max-width: 980px) {
            .sched-head { display: none; }
            .sched-row, .sched-source { grid-template-columns: 28px 1fr; }
            .sched-row .when, .sched-source .when { grid-column: 1 / -1; }
        }
