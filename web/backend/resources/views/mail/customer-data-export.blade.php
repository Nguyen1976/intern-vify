Xin chào {{ $shopName }},

Một khách hàng của cửa hàng đã yêu cầu xem dữ liệu cá nhân (GDPR / luật bảo vệ dữ liệu).
Shopify đã chuyển yêu cầu này tới ứng dụng {{ config('app.name') }}.

- Mã yêu cầu: {{ $dataRequestId ?? '(không có)' }}
- Mã khách hàng trên Shopify: {{ $customerId }}

@if ($hasData)
File JSON đính kèm chứa toàn bộ dữ liệu ứng dụng đang lưu về khách hàng này.
@else
Ứng dụng KHÔNG lưu dữ liệu cá nhân nào của khách hàng này. File JSON đính kèm xác nhận điều đó.
@endif

Vui lòng chuyển thông tin này cho khách hàng theo quy trình của cửa hàng.
Email được gửi tự động; không trả lời email này.
