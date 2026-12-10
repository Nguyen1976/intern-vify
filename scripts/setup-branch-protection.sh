#!/bin/sh
# Thiết lập bảo vệ nhánh trên GitHub cho quy trình trong CONTRIBUTING.md.
# CẦN QUYỀN ADMIN của repo. Chạy một lần:  sh scripts/setup-branch-protection.sh
#
#  - main: bắt buộc qua Pull Request (không bắt buộc approve), bắt buộc check "branch-policy" pass,
#          cấm push trực tiếp, cấm force-push, cấm xoá
#  - dev : bắt buộc qua Pull Request, bắt buộc check "branch-policy" pass, cấm force-push, cấm xoá
#  - đặt dev làm nhánh mặc định (PR mới sẽ mặc định nhắm vào dev)
set -e

REPO="${REPO:-Nguyen1976/intern-vify}"

ruleset() {
    name="$1"; branch="$2"; approvals="$3"
    # Xoá ruleset cùng tên (nếu có) để script chạy lại được nhiều lần
    for id in $(gh api "repos/$REPO/rulesets" --jq ".[] | select(.name == \"$name\") | .id"); do
        gh api -X DELETE "repos/$REPO/rulesets/$id" >/dev/null
    done

    gh api -X POST "repos/$REPO/rulesets" --input - >/dev/null <<JSON
{
  "name": "$name",
  "target": "branch",
  "enforcement": "active",
  "conditions": { "ref_name": { "include": ["refs/heads/$branch"], "exclude": [] } },
  "rules": [
    { "type": "deletion" },
    { "type": "non_fast_forward" },
    { "type": "pull_request", "parameters": {
        "required_approving_review_count": $approvals,
        "dismiss_stale_reviews_on_push": true,
        "require_code_owner_review": false,
        "require_last_push_approval": false,
        "required_review_thread_resolution": true
    } },
    { "type": "required_status_checks", "parameters": {
        "strict_required_status_checks_policy": false,
        "required_status_checks": [ { "context": "branch-policy" } ]
    } }
  ]
}
JSON
    echo "✔ ruleset '$name' cho nhánh $branch"
}

ruleset "protect-main" main 0
ruleset "protect-dev" dev 0

gh api -X PATCH "repos/$REPO" -f default_branch=dev >/dev/null
echo "✔ nhánh mặc định: dev"
