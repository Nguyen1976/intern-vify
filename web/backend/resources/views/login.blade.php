<!DOCTYPE html>
<html lang="vi">
<head>
    <meta charset="utf-8">
    <title>Đăng nhập</title>
</head>
<body style="font-family: sans-serif; max-width: 420px; margin: 80px auto;">
    <h2>Đăng nhập bằng cửa hàng Shopify</h2>
    <form method="POST" action="{{ route('login.submit') }}">
        @csrf
        <input name="shop" value="{{ old('shop') }}"
               placeholder="ten-shop.myshopify.com"
               required style="width:100%; padding:8px;">
        @error('shop') <p style="color:red">{{ $message }}</p> @enderror
        <button type="submit" style="margin-top:12px; padding:8px 16px;">Cài đặt / Đăng nhập</button>
    </form>
</body>
</html>