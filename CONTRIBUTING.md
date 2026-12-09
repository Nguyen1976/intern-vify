# Quy trình làm việc với nhánh

Đọc hết trang này trước khi commit lần đầu. Các quy tắc dưới đây **được GitHub chặn tự động**:
làm sai thì không push được hoặc không merge được.

## Tóm tắt

```
main  ◄──── PR (chỉ từ dev, cần 1 approve) ──── dev ◄──── PR ──── feature/…, fix/…, chore/…
 (bản ổn định)                                  (nhánh phát triển chung)   (nhánh của bạn)
```

1. **Không bao giờ push trực tiếp lên `main`.**
2. **Mọi việc đều bắt đầu từ `dev`**: tạo nhánh mới từ `dev` mới nhất.
3. Xong việc thì mở **Pull Request vào `dev`**.
4. Khi `dev` ổn định, mở **Pull Request `dev` → `main`** để phát hành.

## Các nhánh

| Nhánh | Vai trò | Ai được đẩy code vào |
|---|---|---|
| `main` | Bản ổn định, sẵn sàng deploy | Chỉ qua PR **từ `dev`**, cần **1 approve** |
| `dev` | Nhánh phát triển chung, nhánh mặc định của repo | Chỉ qua PR từ nhánh công việc |
| `feature/*`, `fix/*`… | Nhánh của từng người, từng việc | Bạn push thoải mái |

## Đặt tên nhánh

Nhánh mở PR vào `dev` **bắt buộc** có một trong các tiền tố sau:

| Tiền tố | Dùng khi | Ví dụ |
|---|---|---|
| `feature/` | Thêm tính năng | `feature/order-list` |
| `fix/` | Sửa lỗi | `fix/oauth-redirect-uri` |
| `chore/` | Cấu hình, dependency, tooling | `chore/upgrade-vite` |
| `docs/` | Tài liệu | `docs/setup-guide` |
| `refactor/` | Sửa cấu trúc code, không đổi hành vi | `refactor/shop-service` |
| `test/` | Chỉ thêm hoặc sửa test | `test/session-token` |

Phần sau tiền tố viết thường, nối bằng dấu `-`, ngắn gọn và mô tả đúng việc.

## Làm một việc từ đầu đến cuối

```sh
# 1. Lấy dev mới nhất
git checkout dev
git pull

# 2. Tạo nhánh từ dev
git checkout -b feature/ten-tinh-nang

# 3. Code, commit
git add -A
git commit -m "Thêm màn danh sách đơn hàng"

# 4. Đẩy nhánh của bạn lên
git push -u origin feature/ten-tinh-nang

# 5. Mở Pull Request vào dev
gh pr create --base dev --fill
```

Trước khi mở PR:

- Chạy test: `cd web/backend && php artisan test`
- Build được frontend: `npm run build`
- Cập nhật nhánh với `dev` nếu `dev` đã thay đổi:
  ```sh
  git fetch origin
  git rebase origin/dev        # hoặc: git merge origin/dev
  git push --force-with-lease  # chỉ force-push nhánh của CHÍNH BẠN
  ```

Sau khi PR được merge, xoá nhánh và quay về `dev`:

```sh
git checkout dev && git pull
git branch -d feature/ten-tinh-nang
```

## Phát hành lên `main`

Khi `dev` đã ổn định (test pass, đã kiểm tra trên dev store):

```sh
gh pr create --base main --head dev --title "Release: <mô tả ngắn>"
```

PR này cần **1 người approve** rồi mới merge được.

## Những gì bị chặn và chặn ở đâu

| Hành động | Bị chặn bởi |
|---|---|
| `git push` lên `main` | Git hook ở máy (`.githooks/pre-push`) **và** ruleset trên GitHub |
| Merge vào `main` mà không qua PR | Ruleset `protect-main` |
| Merge PR vào `main` chưa có approve | Ruleset `protect-main` |
| PR vào `main` từ nhánh khác `dev` | GitHub Action `Branch policy` (check bắt buộc) |
| PR vào `dev` từ nhánh đặt sai tên | GitHub Action `Branch policy` (check bắt buộc) |
| Push thẳng lên `dev` | Ruleset `protect-dev` |
| Force-push hoặc xoá `main`, `dev` | Ruleset `protect-main` và `protect-dev` |

Git hook được bật **tự động khi chạy `npm install`** ở thư mục gốc. Kiểm tra bằng:

```sh
git config core.hooksPath     # phải ra: .githooks
```

Nếu chưa có thì chạy `git config core.hooksPath .githooks`.

## Lỡ làm sai thì sửa thế nào

**Đã commit thẳng trên `dev` hoặc `main` ở máy (chưa push được):** chuyển các commit đó sang nhánh mới.

```sh
git checkout -b feature/ten-viec        # nhánh mới giữ nguyên các commit vừa làm
git checkout dev
git reset --hard origin/dev             # đưa dev ở máy về đúng như trên GitHub
git checkout feature/ten-viec
git push -u origin feature/ten-viec     # rồi mở PR vào dev
```

**Tạo nhánh từ `main` thay vì `dev`:** chuyển gốc của nhánh sang `dev`.

```sh
git rebase --onto origin/dev origin/main feature/ten-viec
```

**Đặt sai tên nhánh:** đổi tên rồi đẩy lại.

```sh
git branch -m ten-sai feature/ten-dung
git push -u origin feature/ten-dung
git push origin --delete ten-sai
```

Một PR đang mở không đổi được nhánh nguồn. Hãy đóng PR cũ và mở PR mới từ nhánh đã đổi tên.

## Không được làm

- Push lên `main`, kể cả bằng `--no-verify`. GitHub vẫn chặn, và đó là vi phạm quy trình.
- Force-push lên `dev` hoặc `main`.
- Commit file bí mật: `.env`, file dump database `*.sql`, `shopify.app.local.toml` (đã có trong `.gitignore`, đừng ép thêm bằng `git add -f`).
- Merge PR của chính mình vào `main` khi chưa có người khác review.

## Dành cho admin repo

Thiết lập hoặc khôi phục bảo vệ nhánh trên GitHub (cần quyền admin, chạy lại bao nhiêu lần cũng được):

```sh
sh scripts/setup-branch-protection.sh
```
