-- Dữ liệu giả lập để thử tải: 150 đơn vị x 500 người có hồ sơ kỳ MOCK-2027, kỳ TAI-2028 còn trống, 50 đơn vị có khoảng 100 người đã có Bản sao số.
-- Nhân bản từ dữ liệu mẫu, chỉ chạy qua run.sh trên CSDL có tên kết thúc bằng _load_test.
SET SESSION foreign_key_checks = 0;
SET @demo = (SELECT id FROM organizations WHERE slug = 'demo');
SET @core = (SELECT id FROM organizations WHERE slug = 'mau-loi-doanh-nghiep');
SET @from = (SELECT id FROM reporting_periods WHERE code = 'MOCK-2027');
SET @kho  = (SELECT job_position_id FROM gap_summaries WHERE organization_id = @core ORDER BY version_no DESC LIMIT 1);
SET @rule = (SELECT id FROM role_profiles WHERE job_position_id = @kho AND status = 'active');
SET @hash = (SELECT password FROM users WHERE email = 'tai-goc@load.test');

CREATE TABLE zz_ward AS SELECT ROW_NUMBER() OVER (ORDER BY province_code <> '25', ward_code) k, ward_code FROM wards LIMIT 150;
CREATE TABLE zz_o (k INT PRIMARY KEY, id CHAR(36), pos CHAR(36), prof CHAR(36), ward CHAR(5));
INSERT INTO zz_o SELECT k, UUID(), UUID(), UUID(), ward_code FROM zz_ward;
CREATE TABLE zz_x AS SELECT * FROM organizations WHERE id = @demo;
UPDATE zz_x SET owner_id = NULL, tax_code = NULL, email_domain = NULL;
CREATE TABLE zz_n LIKE organizations;
DELIMITER //
CREATE PROCEDURE zz_orgs() BEGIN
  DECLARE i INT DEFAULT 1;
  WHILE i <= 150 DO
    UPDATE zz_x SET id = (SELECT id FROM zz_o WHERE k = i), slug = CONCAT('tai-', i), name = CONCAT('Đơn vị tải ', i);
    INSERT INTO organizations SELECT * FROM zz_x;
    SET i = i + 1;
  END WHILE;
END//
DELIMITER ;
CALL zz_orgs();

INSERT INTO reporting_periods (id, code, name, starts_on, ends_on, status, created_at, updated_at) VALUES (UUID(), 'TAI-2028', 'Kỳ thử tải 2028', '2028-01-01', '2028-12-31', 'nhap', NOW(), NOW());

-- a nhập, b xác nhận, m quản lý đơn vị, x xem báo cáo
CREATE TABLE zz_u (id CHAR(36), email VARCHAR(80), org CHAR(36), role VARCHAR(30));
INSERT INTO zz_u SELECT UUID(), CONCAT('tai-a', k, '@load.test'), id, 'business_admin' FROM zz_o;
INSERT INTO zz_u SELECT UUID(), CONCAT('tai-b', k, '@load.test'), id, 'business_admin' FROM zz_o;
INSERT INTO zz_u SELECT UUID(), CONCAT('tai-m', k, '@load.test'), id, 'org_manager' FROM zz_o WHERE k <= 50;
INSERT INTO zz_u SELECT UUID(), CONCAT('tai-x', k, '@load.test'), @demo, 'regulator' FROM zz_o WHERE k <= 50;
INSERT INTO users (id, name, email, email_verified_at, password, organization_id, status, created_at, updated_at) SELECT id, email, email, NOW(), @hash, org, 'active', NOW(), NOW() FROM zz_u;
INSERT INTO model_has_roles (role_id, model_type, model_id, organization_id)
  SELECT r.id, (SELECT model_type FROM model_has_roles LIMIT 1), u.id, u.org FROM zz_u u JOIN roles r ON r.name = u.role;

-- hồ sơ lao động
CREATE TABLE zz_s AS SELECT ROW_NUMBER() OVER () n, s.* FROM (SELECT l.person_id src, MIN(c.id) csrc FROM labor_profiles l JOIN consents c ON c.person_id = l.person_id AND c.organization_id = @demo
  AND c.purpose = 'labor_statistics' AND c.withdrawn_at IS NULL WHERE l.period_id = @from AND l.status = 'da_xac_nhan' GROUP BY 1) s;
CREATE TABLE zz_m (k INT, src CHAR(36), csrc CHAR(36), id CHAR(36), cid CHAR(36), KEY (src), KEY (csrc));
INSERT INTO zz_m SELECT o.k, t.src, t.csrc, UUID(), UUID() FROM zz_o o JOIN (SELECT s.src, s.csrc FROM zz_s s JOIN (SELECT 1 c UNION SELECT 2 UNION SELECT 3 UNION SELECT 4) x ORDER BY x.c, s.n LIMIT 500) t;
INSERT INTO persons (id, full_name, gender, is_independent, is_synthetic, created_at, updated_at)
  SELECT m.id, CONCAT('Người tải ', LEFT(m.id, 8)), p.gender, 1, 1, NOW(), NOW() FROM zz_m m JOIN persons p ON p.id = m.src;
INSERT INTO consents (id, person_id, organization_id, purpose, legal_basis, policy_version, proof_reference, granted_at, expires_at, created_at, updated_at)
  SELECT m.cid, m.id, o.id, c.purpose, c.legal_basis, c.policy_version, c.proof_reference, c.granted_at, c.expires_at, NOW(), NOW() FROM zz_m m JOIN zz_o o ON o.k = m.k JOIN consents c ON c.id = m.csrc;
INSERT INTO consent_scopes (id, consent_id, data_category, is_allowed, created_at, updated_at) SELECT UUID(), m.cid, s.data_category, s.is_allowed, NOW(), NOW() FROM zz_m m JOIN consent_scopes s ON s.consent_id = m.csrc;
INSERT INTO labor_profiles (id, person_id, period_id, birth_year, employment_status, formality, job_category_id, ward_code, qualification_level, academic_major_id, digital_skill_level, social_insurance,
    wants_training, training_major_id, is_grassroots_official, gender, area_type, trade_experience_years, is_skilled_uncertified, is_synthetic, status, created_at, updated_at)
  SELECT UUID(), m.id, @from, l.birth_year, l.employment_status, l.formality, l.job_category_id, o.ward, l.qualification_level, l.academic_major_id, l.digital_skill_level, l.social_insurance,
    l.wants_training, l.training_major_id, l.is_grassroots_official, l.gender, l.area_type, l.trade_experience_years, l.is_skilled_uncertified, 1, 'da_xac_nhan', NOW(), NOW()
  FROM zz_m m JOIN zz_o o ON o.k = m.k JOIN labor_profiles l ON l.person_id = m.src AND l.period_id = @from;

-- năng lực: vị trí kho của đơn vị mẫu, nhân cho 50 đơn vị, mỗi đơn vị tối đa 100 người
INSERT INTO job_positions (id, organization_id, job_category_id, code, name, sector_type, status, created_at, updated_at) SELECT o.pos, o.id, p.job_category_id, p.code, p.name, p.sector_type, 'active', NOW(), NOW() FROM zz_o o JOIN job_positions p ON p.id = @kho WHERE o.k <= 50;
INSERT INTO role_profiles (id, organization_id, job_position_id, framework_code, version_no, status, effective_from, created_at, updated_at) SELECT o.prof, o.id, o.pos, r.framework_code, 1, 'active', r.effective_from, NOW(), NOW() FROM zz_o o JOIN role_profiles r ON r.id = @rule WHERE o.k <= 50;
INSERT INTO role_profile_competencies (id, role_profile_id, competency_id, competency_label, min_level, target_level, is_mandatory, created_at, updated_at)
  SELECT UUID(), o.prof, c.competency_id, c.competency_label, c.min_level, c.target_level, c.is_mandatory, NOW(), NOW() FROM zz_o o JOIN role_profile_competencies c ON c.role_profile_id = @rule WHERE o.k <= 50;
CREATE TABLE zz_w AS SELECT m.person_id src, MIN(c.id) csrc, MIN(m.role_id) role_id FROM memberships m JOIN persons p ON p.id = m.person_id AND p.merged_into_person_id IS NULL
  JOIN consents c ON c.person_id = m.person_id AND c.organization_id = @core AND c.purpose = 'competency_twin' AND c.withdrawn_at IS NULL WHERE m.position_id = @kho GROUP BY 1;
CREATE TABLE zz_t (k INT, src CHAR(36), csrc CHAR(36), role_id BIGINT, id CHAR(36), cid CHAR(36), KEY (src));
INSERT INTO zz_t SELECT o.k, t.src, t.csrc, t.role_id, UUID(), UUID() FROM zz_o o JOIN (SELECT w.* FROM zz_w w JOIN seq_1_to_20 x ORDER BY x.seq, w.src LIMIT 100) t WHERE o.k <= 50;
INSERT INTO persons (id, full_name, is_independent, is_synthetic, created_at, updated_at) SELECT id, CONCAT('Người kho tải ', LEFT(id, 8)), 0, 1, NOW(), NOW() FROM zz_t;
INSERT INTO memberships (id, person_id, organization_id, role_id, effective_from, status, position_id, created_at, updated_at) SELECT UUID(), t.id, o.id, t.role_id, '2026-01-01', 'active', o.pos, NOW(), NOW() FROM zz_t t JOIN zz_o o ON o.k = t.k;
INSERT INTO consents (id, person_id, organization_id, purpose, legal_basis, policy_version, proof_reference, granted_at, expires_at, created_at, updated_at)
  SELECT t.cid, t.id, o.id, c.purpose, c.legal_basis, c.policy_version, c.proof_reference, c.granted_at, c.expires_at, NOW(), NOW() FROM zz_t t JOIN zz_o o ON o.k = t.k JOIN consents c ON c.id = t.csrc;
INSERT INTO consent_scopes (id, consent_id, data_category, is_allowed, created_at, updated_at) SELECT UUID(), t.cid, s.data_category, s.is_allowed, NOW(), NOW() FROM zz_t t JOIN consent_scopes s ON s.consent_id = t.csrc;
CREATE TABLE zz_d AS SELECT UUID() id, UUID() snap, t.id person, o.id org, n.competency_id, n.current_snapshot_id old FROM zz_t t JOIN zz_o o ON o.k = t.k JOIN twin_state_nodes n ON n.person_id = t.src AND n.organization_id = @core AND n.deleted_at IS NULL AND n.current_snapshot_id IS NOT NULL;
INSERT INTO twin_state_nodes (id, person_id, competency_id, organization_id, current_snapshot_id, status, is_synthetic, created_at, updated_at) SELECT id, person, competency_id, org, snap, 'active', 1, NOW(), NOW() FROM zz_d;
INSERT INTO twin_snapshots (id, state_node_id, version_number, trigger_event_id, framework_version_id, scoring_rule_version_id, proficiency_level_id, numeric_score, confidence_level, snapshot_hash, hash_version, status, created_at, updated_at)
  SELECT d.snap, d.id, 1, s.trigger_event_id, s.framework_version_id, s.scoring_rule_version_id, s.proficiency_level_id, s.numeric_score, s.confidence_level, s.snapshot_hash, s.hash_version, s.status, NOW(), NOW() FROM zz_d d JOIN twin_snapshots s ON s.id = d.old;

DROP PROCEDURE zz_orgs;
DROP TABLE zz_ward, zz_o, zz_x, zz_n, zz_u, zz_s, zz_m, zz_w, zz_t, zz_d;
ANALYZE TABLE labor_profiles, persons, consents, consent_scopes, twin_state_nodes, twin_snapshots, memberships, users;
SELECT (SELECT COUNT(*) FROM labor_profiles) ho_so, (SELECT COUNT(*) FROM organizations) don_vi, (SELECT COUNT(*) FROM twin_state_nodes) nang_luc, (SELECT COUNT(*) FROM users) tai_khoan;
