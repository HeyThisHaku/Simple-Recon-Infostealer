import socket
import subprocess
import os
import ctypes
import sys
import requests
from datetime import datetime
from http.server import HTTPServer, BaseHTTPRequestHandler
#parameterize the endpoint url example python send.py --endpoint-url http://localhost:8000
endpoint_url = sys.argv[sys.argv.index('--endpoint-url') + 1]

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
        print(endpoint_url)
        aw = requests.post(endpoint_url, json=data_json, headers=headers, params={"file": '{}.json'.format(socket.gethostname())},)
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
   return {"partition_info": text.stdout}

def get_user():
    """
    Get the current user information.

    Returns:
        dict: A dictionary containing the current user information.
    """
    #powershell -Command "Get-LocalUser | Select-Object Name, SID"
    result = subprocess.run(["powershell", "-Command", "Get-LocalUser | Select-Object Name, SID"], capture_output=True, text=True)
    return {"user_info": result.stdout}

def get_service():
    #netstat -ano
    result = subprocess.run(["netstat", "-ano"], capture_output=True, text=True)
    return {"service_info": result.stdout}

def send_startup():
    # Get-ChildItem -Path $env:USERPROFILE -Filter "NTUSER.DAT" -Force | ForEach-Object { [Convert]::ToBase64String([System.IO.File]::ReadAllBytes($_.FullName)) }
    temp_path = os.path.expandvars(r"%temp%")
    os.system('echo yes | reg export HKCU\\Software\\Microsoft\\Windows\\CurrentVersion\\Run %temp%\\temp.reg')
    temp_reg = os.path.expandvars(r"%temp%\\temp.reg")
    # with open(temp_reg, "rb") as f:
    #     print(f.read().hex())
    base64_data = subprocess.run(["powershell", "-Command", f"[Convert]::ToBase64String([System.IO.File]::ReadAllBytes('{temp_reg}'))"], capture_output=True, text=True)
    return {"startup_data": base64_data.stdout}

def is_admin() -> bool:
    try:
        return bool(ctypes.windll.shell32.IsUserAnAdmin())
    except Exception:
        return False

if __name__ == "__main__":
    if not is_admin():
        params = " ".join(f'"{arg}"' for arg in sys.argv)
        ctypes.windll.shell32.ShellExecuteW(
            None, "runas", sys.executable, params, None, 1
        )
        sys.exit(0) 
    list_info = get_info() | get_partition() | get_user() | get_service() | send_startup() 
    send_to_http(list_info)
