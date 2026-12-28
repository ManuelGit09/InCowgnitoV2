import google.generativeai as genai

keys = [
    "AIzaSyDQMEhpZHOvHZxRKVqJvOlqPJnOKNSLTHI",
    "AIzaSyA7pp2m6QsoYKJ-a3iaix0je69IykzKudQ",
    "AIzaSyDokqKoynyiI9wIpch5svOWyXZKOeUbVA8"
]

for key in keys:
    print(f"\n--- Listing Models for Key: {key[:10]}... ---")
    try:
        genai.configure(api_key=key)
        for m in genai.list_models():
            if 'generateContent' in m.supported_generation_methods:
                print(m.name)
    except Exception as e:
        print(f"Error: {e}")
