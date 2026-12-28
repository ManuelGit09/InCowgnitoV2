#!/bin/bash

# InCOWgnito Integration - Quick Start Script

echo "=================================="
echo "InCOWgnito - Quick Start"
echo "=================================="
echo ""

# Check if Python is installed
if ! command -v python3 &> /dev/null; then
    echo "❌ Python 3 is not installed"
    exit 1
fi

echo "✓ Python 3 found"

# Check if Flask is installed
if ! python3 -c "import flask" 2>/dev/null; then
    echo "⚠️  Flask not installed"
    echo "Installing required packages..."
    pip install -r requirements.txt
fi

echo "✓ Flask installed"

# Check if users.db exists
if [ ! -f "users.db" ]; then
    echo "⚠️  users.db not found"
    echo "The database will be created automatically"
fi

echo ""
echo "=================================="
echo "Starting API Bridge Server..."
echo "=================================="
echo ""
echo "API will be available at: http://localhost:5000"
echo "Press Ctrl+C to stop"
echo ""

# Start the Flask API
python3 api_bridge.py
