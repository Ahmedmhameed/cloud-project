import pandas as pd

# 1. قراءة جميع أوراق العمل الموجودة في ملف الإكسل
excel_file = 'data/online_retail_II.xlsx'
all_sheets = pd.read_excel(excel_file, sheet_name=None)

# 2. دمج جميع الأوراق في جدول واحد
df = pd.concat(all_sheets.values(), ignore_index=True)

# 3. التأكد من ترتيب الأعمدة وحفظ الملف بصيغة CSV مفصولة بفواصل
columns = ['Invoice', 'StockCode', 'Description', 'Quantity', 'InvoiceDate', 'Price', 'Customer ID', 'Country']
df = df[columns]

df.to_csv('online_retail_II.csv', index=False, sep=',', encoding='utf-8-sig')

print("تم تحويل الملف بنجاح إلى online_retail_II.csv!")
