-- Экономика корма: сколько корма реально приходит ученикам и сколько они скармливают.
-- Запускать руками на боевой базе (MySQL 8 — нужен JSON_TABLE в шаге 1).
-- Ученики = role 2, без демо и без «Не учитывать» (crm_excluded).
--
-- Журнала корма в базе нет (FishFoodService просто меняет fish_corm_balance),
-- поэтому приход собирается по таблицам-источникам. Не видны: корм за раунды
-- самопроверки в старых сессиях до 07.11 и отменённые попытки домашек — мелочь.
-- «Вход в день» — оценка: дни активности (user_activity_days) × 3, бонус же
-- даётся при заходе на дашборд, почти всегда совпадает.

SET @from = '2026-12-02';  -- начало новой экономики (корм за эфир, 1 корм за часть 1)

-- ─── Шаг 1. Приход корма по источникам на ученика, с пересчётом на 30 дней ───
SELECT x.*, ROUND(x.vsego / GREATEST(DATEDIFF(CURDATE(), @from), 1) * 30) AS v_mesyac
FROM (
SELECT
    u.id,
    u.name,
    COALESCE(v.live, 0)          AS efir,
    COALESCE(cr.chat, 0)         AS chat_otvety,
    COALESCE(ad.days, 0) * 3     AS vhod_ocenka,
    COALESCE(tr.trainers, 0)     AS trenazhery,
    COALESCE(hw.tasks, 0)        AS domashki_zadaniya,
    COALESCE(hb.bonus, 0)        AS domashki_v_srok,
    COALESCE(v.live, 0) + COALESCE(cr.chat, 0) + COALESCE(ad.days, 0) * 3
        + COALESCE(tr.trainers, 0) + COALESCE(hw.tasks, 0) + COALESCE(hb.bonus, 0) AS vsego,
    u.fish_total_fed             AS skormleno_vsego,
    u.fish_corm_balance          AS balans
FROM users u
LEFT JOIN (SELECT user_id, SUM(live_corm) AS live
           FROM lesson_views WHERE last_watched_at >= @from GROUP BY user_id) v ON v.user_id = u.id
LEFT JOIN (SELECT user_id, SUM(corm) AS chat
           FROM chat_rewards WHERE created_at >= @from GROUP BY user_id) cr ON cr.user_id = u.id
LEFT JOIN (SELECT user_id, COUNT(*) AS days
           FROM user_activity_days WHERE date >= @from GROUP BY user_id) ad ON ad.user_id = u.id
LEFT JOIN (SELECT user_id, SUM(c) AS trainers FROM (
               SELECT user_id, corm_awarded AS c FROM term_sessions      WHERE day >= @from
     UNION ALL SELECT user_id, corm_awarded      FROM hist_sessions      WHERE day >= @from
     UNION ALL SELECT user_id, corm_awarded      FROM person_sessions    WHERE day >= @from
     UNION ALL SELECT user_id, corm_awarded      FROM statement_sessions WHERE day >= @from
     UNION ALL SELECT user_id, corm_awarded      FROM task_rounds        WHERE day >= @from
     UNION ALL SELECT user_id, corm_awarded      FROM task_reviews       WHERE updated_at >= @from
           ) t GROUP BY user_id) tr ON tr.user_id = u.id
-- Корм за задания домашек лежит в per_task_results[..].fish_awarded;
-- перенесённые из прошлой попытки (carried) уже посчитаны в той попытке.
LEFT JOIN (SELECT s.user_id, SUM(j.fa) AS tasks
           FROM submissions s,
                JSON_TABLE(s.per_task_results, '$.*' COLUMNS (
                    fa      INT  PATH '$.fish_awarded' DEFAULT '0' ON EMPTY,
                    carried JSON PATH '$.carried'
                )) j
           WHERE s.submitted_at >= @from AND (j.carried IS NULL OR j.carried <> CAST('true' AS JSON))
           GROUP BY s.user_id) hw ON hw.user_id = u.id
LEFT JOIN (SELECT user_id, COUNT(*) * 5 AS bonus
           FROM submissions
           WHERE submitted_at >= @from AND status <> 'expired'
           GROUP BY user_id) hb ON hb.user_id = u.id
WHERE u.role = 2 AND u.is_demo = 0 AND u.crm_excluded = 0
) x
WHERE x.vsego > 0
ORDER BY x.vsego DESC;


-- ─── Шаг 2. Снимок «сколько скормлено» — запустить СЕЙЧАС один раз ───
-- Уровень растёт от скормленного (fish_total_fed), а не от заработанного:
-- часть корма уходит в магазин. Сравнить можно только со снимком.
CREATE TABLE IF NOT EXISTS corm_snapshot_20261203 AS
SELECT id AS user_id, fish_total_fed, fish_corm_balance, NOW() AS taken_at
FROM users
WHERE role = 2 AND is_demo = 0 AND crm_excluded = 0;


-- ─── Шаг 3. Через 2–3 недели: рост акулы на ученика, в пересчёте на 30 дней ───
-- Сколько месяцев до выпускника = (1000 − fish_total_fed) / skormil_v_mesyac.
SELECT
    u.id,
    u.name,
    u.fish_total_fed - s.fish_total_fed AS skormil_za_period,
    ROUND((u.fish_total_fed - s.fish_total_fed)
          / GREATEST(DATEDIFF(NOW(), s.taken_at), 1) * 30) AS skormil_v_mesyac,
    u.fish_total_fed AS skormleno_vsego,
    CASE WHEN u.fish_total_fed >= 1000 THEN 'уже выпускник'
         WHEN u.fish_total_fed = s.fish_total_fed THEN '—'
         ELSE ROUND((1000 - u.fish_total_fed)
                    / ((u.fish_total_fed - s.fish_total_fed) / GREATEST(DATEDIFF(NOW(), s.taken_at), 1) * 30), 1)
    END AS mesyacev_do_vypusknika
FROM corm_snapshot_20261203 s
JOIN users u ON u.id = s.user_id
ORDER BY skormil_za_period DESC;

-- Когда анализ закончен: DROP TABLE corm_snapshot_20261203;
