import socket
import subprocess
import os
import requests
from datetime import datetime
from http.server import HTTPServer, BaseHTTPRequestHandler
endpoint_url = "http://0.0.0.0:8000"  # Default to localhost if not set

class SimpleHandler(BaseHTTPRequestHandler):
    def do_POST(self):
        #read json data from the request body and write to file
        #get header-ip
        content_length = int(self.headers['Content-Length'])
        post_data = self.rfile.read(content_length)
        ip = self.headers.get('X-Forwarded-For', self.client_address[0])
        open(f'{ip}-{datetime.now().strftime("%Y-%m-%d_%H-%M-%S")}.json', 'wb').write(post_data)
        self.send_response(200)

def get_local_ip():
  s = socket.socket(socket.AF_INET, socket.SOCK_DGRAM)
  try:
    # Connects to a dummy external IP to force routing table lookup
    s.connect(("8.8.8.8", 80))
    ip = s.getsockname()[0]
  except Exception:
    ip = "127.0.0.1"
  finally:
    s.close()
  return ip

def listen_http():
    """
    Listen for incoming HTTP requests.

    This function is a placeholder for the logic to listen for HTTP requests.
    In a real implementation, you would use a web framework like Flask or FastAPI
    to handle incoming requests.

    Returns:
        None
    """
    # Placeholder for listening logic
    print("Listening for incoming HTTP requests...")
    server = HTTPServer(("localhost", 8000), SimpleHandler)
    server.serve_forever()  

def send_to_http(data_json):
    """
    Send data to an HTTP endpoint + use xheader ip

    Args:
        data_json (dict): The data to be sent in JSON format.

    Returns:
        response (requests.Response): The response from the HTTP request.
    """
    
    if not endpoint_url:
        raise ValueError("HTTP_ENDPOINT_URL environment variable is not set.")

    try:
        headers = {
            'Content-Type': 'application/json',
            'X-Forwarded-For': get_local_ip()  # Use the local IP address
        }
        requests.post(endpoint_url, json=data_json, headers=headers)
        return True
    except requests.exceptions.RequestException as e:
        print(f"An error occurred while sending data: {e}")
        return None


# Get Info
def get_info():
    """
    Get system information.

    Returns:
        dict: A dictionary containing system information.
    """
    info = {
        "hostname": socket.gethostname(),
        "ip_address": get_local_ip(),
        "timestamp": datetime.now().strftime("%Y-%m-%d %H:%M:%S")
    }
    return info

def get_partition():
   text = subprocess.run(["powershell", "-Command", "Get-Partition | Format-Table -AutoSize"], capture_output=True, text=True)
   return {"partition_info": text.stdout.json()}

if __name__ == "__main__":
    listen_http()
    # send_to_http({"message": "Hello, World!"})
    list_info = {
       get_info(),
       get_partition()
    }
    send_to_http(list_info)