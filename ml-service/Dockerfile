FROM python:3.12-slim

WORKDIR /app

COPY requirements.txt .
RUN pip install --no-cache-dir -r requirements.txt

COPY train_models.py app.py ./
COPY tests ./tests

# Entraînement initial des modèles au build pour un démarrage instantané
RUN python train_models.py

EXPOSE 8001

CMD ["uvicorn", "app:app", "--host", "0.0.0.0", "--port", "8001"]
