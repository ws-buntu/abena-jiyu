# -*- coding: utf-8 -*-
import iop
import pymysql

DB_HOST = 'localhost'
DB_USER = 'your_cpanel_db_user'
DB_PASSWORD = 'your_db_password'
DB_NAME = 'your_cpanel_db_name'

GATEWAY_URL = 'https://api-pre.aliexpress.com/sync'
APP_KEY = '33505222'
APP_SECRET = 'e1fed6b34feb26aabc391d187732af93'
ACCESS_TOKEN = '50000001a27l15rndYBjw6PrtFFHPGZfy09k1Cp1bd8597fsduP0RsNy0jhF6FL'


def sync_products():
    print("Connecting to MySQL database...")
    connection = pymysql.connect(
        host=DB_HOST,
        user=DB_USER,
        password=DB_PASSWORD,
        database=DB_NAME,
        charset='utf8mb4',
        cursorclass=pymysql.cursors.DictCursor
    )

    client = iop.IopClient(GATEWAY_URL, APP_KEY, APP_SECRET)
    request = iop.IopRequest('aliexpress.item.redefining.findaeproductbyid', 'POST')
    request.set_simplify()

    target_aliexpress_product_id = '1005001234567890'
    request.add_api_param('product_id', target_aliexpress_product_id)

    print(f"Fetching product {target_aliexpress_product_id} from AliExpress API...")
    response = client.execute(request, ACCESS_TOKEN)

    if response.code == "0" or response.code == 0:
        data = response.body
        product_info = data.get('result', {})
        title = product_info.get('subject', 'AliExpress Imported Product')
        slug = 'aliexpress-' + target_aliexpress_product_id
        description = product_info.get('detail', 'Imported automatically via AliExpress API.')
        price = float(product_info.get('sku_price', 19.99))
        stock = int(product_info.get('ipm_sku_stock', 100))
        image_url = product_info.get('image_path', '')

        try:
            with connection.cursor() as cursor:
                sql = """
                    INSERT INTO products (title, slug, description, price, stock, aliexpress_product_id, image_url, is_active)
                    VALUES (%s, %s, %s, %s, %s, %s, %s, 1)
                    ON DUPLICATE KEY UPDATE 
                    title = VALUES(title),
                    description = VALUES(description),
                    price = VALUES(price),
                    stock = VALUES(stock),
                    image_url = VALUES(image_url),
                    updated_at = CURRENT_TIMESTAMP
                """
                cursor.execute(sql, (title, slug, description, price, stock, target_aliexpress_product_id, image_url))
                connection.commit()
                print(f"Successfully synced product: {title} (ID: {target_aliexpress_product_id})")
        except Exception as e:
            print(f"Database Error during sync: {e}")
        finally:
            connection.close()
    else:
        print(f"AliExpress API Error [{response.code}]: {response.message}")
        

if __name__ == '__main__':
    sync_products()
